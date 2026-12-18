"""Pipeline AI end-to-end.

1. Pengumpulan data      → data.load_* (penjualan, stok, libur, promo, PO berjalan)
2. Praproses             → data.build_series (deret kontinu, isi 0, koreksi stok habis)
3. Missing values        → hari tanpa transaksi = 0, harga di-ffill, hari stok habis diimputasi
4. Normalisasi           → di dalam model (LSTM: skala hanya dari data latih)
5. Pembentukan sequence  → features.ml_matrix / LSTMForecaster._sequences
6. Split berbasis waktu  → evaluation.rolling_origins (latih selalu sebelum uji)
7. Training              → semua kandidat model
8. Evaluasi              → MAE, RMSE, MAPE (aktual>0), sMAPE; hari stok habis tidak dinilai
9. Penyimpanan model     → ai-service/models/<produk>/...
10. Prediksi otomatis    → 30 hari ke depan (7/14/30 & bulanan diturunkan dari sini)
11. Visualisasi          → plots.py (PNG matplotlib) + grafik Chart.js di dashboard Laravel
"""
from __future__ import annotations

import hashlib
import json
import logging
import time
import traceback
from datetime import date, datetime

import numpy as np
import pandas as pd
from sqlalchemy import text

from . import data as D
from .config import settings
from .db import app_settings, engine
from .evaluation import mae, mape, rmse, rolling_origins, smape
from .features import add_price_ratio
from .models import MODEL_LABELS, Forecaster, LSTMForecaster, MovingAverage, available_models, has_tensorflow
from .recommend import explain, recommend

log = logging.getLogger("smartmart.ai")
HORIZON = 30
EXOG_COLS = ["promo", "holiday", "pre_holiday", "price_ratio"]
SIMPLICITY = {"moving_average": 0, "exp_smoothing": 1, "random_forest": 2, "xgboost": 3, "lstm": 4}


class Config:
    def __init__(self, overrides: dict | None = None):
        s = {}
        try:
            s = app_settings()
        except Exception:  # pragma: no cover - DB belum siap
            pass
        s.update(overrides or {})
        self.min_history = int(s.get("ai_min_history_days", 28))
        self.lstm_min = int(s.get("ai_lstm_min_days", 120))
        self.test_days = int(s.get("ai_test_days", 14))
        self.review = int(s.get("ai_review_period", 7))
        self.lead_default = int(s.get("ai_lead_time_default", 3))
        self.service_level = float(s.get("ai_service_level", 0.95))
        self.folds = int(s.get("ai_cv_folds", 2))
        self.lstm_epochs = int(s.get("ai_lstm_epochs", 60))


# ---------------------------------------------------------------- utilitas DB
def _job_update(job_uuid: str | None, **fields):
    if not job_uuid:
        return
    sets = ", ".join(f"{k} = :{k}" for k in fields)
    with engine().begin() as c:
        c.execute(text(f"UPDATE ai_jobs SET {sets}, updated_at = NOW() WHERE job_uuid = :u"), {**fields, "u": job_uuid})


def _job_id(job_uuid: str | None) -> int | None:
    if not job_uuid:
        return None
    with engine().connect() as c:
        return c.execute(text("SELECT id FROM ai_jobs WHERE job_uuid = :u"), {"u": job_uuid}).scalar()


def _hash_series(dates: pd.DatetimeIndex, y: np.ndarray) -> str:
    h = hashlib.sha256()
    h.update(",".join(d.strftime("%Y-%m-%d") for d in dates).encode())
    h.update(np.round(np.asarray(y, float), 4).tobytes())
    return h.hexdigest()


# ---------------------------------------------------------------- evaluasi
def evaluate_model(cls: type[Forecaster], y: np.ndarray, actual: np.ndarray, mask: np.ndarray, exog: pd.DataFrame,
                   origins: list[tuple[int, int]], cfg: Config) -> dict:
    """Validasi rolling-origin. y = target latih (terkoreksi), actual = penjualan aktual, mask = hari yang dinilai."""
    maes, rmses, mapes, smapes = [], [], [], []
    last_actual, last_pred, last_dates = [], [], []
    for start, end in origins:
        model = _instantiate(cls, cfg)
        model.fit(y[:start], exog.iloc[:start])
        pred = model.predict(end - start, exog.iloc[start:end])
        a, m = actual[start:end], mask[start:end].astype(bool)
        if not m.any():
            continue
        maes.append(mae(a[m], pred[m]))
        rmses.append(rmse(a[m], pred[m]))
        mp = mape(a[m], pred[m])
        if mp is not None:
            mapes.append(mp)
        sm = smape(a[m], pred[m])
        if sm is not None:
            smapes.append(sm)
        last_actual, last_pred = a.tolist(), pred.tolist()
        last_dates = [d.strftime("%Y-%m-%d") for d in exog.index[start:end]]
    if not maes:
        raise ValueError("tidak ada hari uji yang valid (stok habis sepanjang periode uji)")
    return {
        "mae": float(np.mean(maes)), "rmse": float(np.mean(rmses)), "mape": float(np.mean(mapes)) if mapes else None,
        "smape": float(np.mean(smapes)) if smapes else None,
        "test_actual": {"dates": last_dates, "values": [round(v, 3) for v in last_actual]},
        "test_predicted": {"dates": last_dates, "values": [round(float(v), 3) for v in last_pred]},
        "folds": len(maes),
    }


def _instantiate(cls: type[Forecaster], cfg: Config) -> Forecaster:
    if cls is LSTMForecaster:
        return LSTMForecaster(seed=settings.seed, epochs=cfg.lstm_epochs)
    return cls(seed=settings.seed)


def candidate_models(n: int, y: np.ndarray, cfg: Config) -> tuple[list[type[Forecaster]], str, str]:
    """Pilih kandidat sesuai kecukupan data (LSTM tidak dipaksakan pada data sedikit/jarang)."""
    need_ml = cfg.min_history + cfg.test_days * cfg.folds
    if n < 14:
        return [MovingAverage], "insufficient", f"Riwayat baru {n} hari (< 14): memakai Moving Average tanpa evaluasi."
    if n < need_ml:
        return [m for m in available_models(False) if m.name in ("moving_average", "exp_smoothing")], "limited", \
            f"Riwayat {n} hari (< {need_ml}): hanya model baseline (Moving Average & Exponential Smoothing)."
    density = float(np.mean(y > 0))
    lstm_ok = n >= cfg.lstm_min + cfg.test_days * cfg.folds and density >= 0.35 and float(np.mean(y)) >= 0.5
    models = available_models(include_lstm=lstm_ok)
    note = "" if lstm_ok else (f"LSTM tidak dipakai: data {n} hari / kepadatan penjualan {density:.0%} belum mencukupi." if has_tensorflow()
                               else "LSTM tidak tersedia (TensorFlow belum terpasang).")
    return models, "ok", note


# ---------------------------------------------------------------- job utama
def run_job(job_uuid: str | None, job_type: str, product_ids: list[int] | None = None, overrides: dict | None = None) -> dict:
    cfg = Config(overrides)
    started = time.time()
    job_id = _job_id(job_uuid)
    run_ts = datetime.now().replace(microsecond=0)
    summary = {"products": 0, "trained": 0, "forecasted": 0, "skipped": 0, "errors": 0, "models": {}}
    try:
        _job_update(job_uuid, status="running", started_at=run_ts, message="Memuat data…")
        end = D.today()
        products = D.load_products(product_ids)
        sales = D.load_daily_sales(end)
        stock_net = D.load_daily_stock_net(end)
        holidays = D.load_holidays()
        promos = D.load_promotions()
        on_order = D.load_on_order()
        _job_update(job_uuid, total_products=len(products))

        series_map = {p.id: D.build_series(p, sales, stock_net, holidays, promos, end) for p in products}
        velocity = {pid: (float(s["qty"].iloc[-30:].mean()) if not s.empty else 0.0) for pid, s in series_map.items()}
        sold = [v for v in velocity.values() if v > 0]
        fast_thr = float(np.percentile(sold, 80)) if sold else 0.0
        slow_thr = float(np.percentile(sold, 20)) if sold else 0.0

        for i, p in enumerate(products, start=1):
            summary["products"] += 1
            try:
                res = _process_product(p, series_map[p.id], job_type, job_id, run_ts, cfg, holidays, promos, on_order.get(p.id, 0.0),
                                       velocity[p.id], fast_thr, slow_thr)
                for k in ("trained", "forecasted", "skipped"):
                    summary[k] += res.get(k, 0)
                if res.get("model"):
                    summary["models"][res["model"]] = summary["models"].get(res["model"], 0) + 1
            except Exception as exc:  # satu produk gagal tidak menghentikan job
                summary["errors"] += 1
                log.exception("Produk %s gagal: %s", p.id, exc)
            if i % 3 == 0 or i == len(products):
                _job_update(job_uuid, processed_products=i, message=f"Memproses {i}/{len(products)}: {p.name}")

        msg = (f"Selesai dalam {time.time() - started:.0f} dtk. Produk {summary['products']}, dilatih {summary['trained']}, "
               f"diprediksi {summary['forecasted']}, tanpa data {summary['skipped']}, gagal {summary['errors']}. "
               f"Model terpilih: " + ", ".join(f"{MODEL_LABELS.get(k, k)} {v}" for k, v in summary["models"].items()))
        _job_update(job_uuid, status="success", finished_at=datetime.now().replace(microsecond=0), message=msg)
        summary["message"] = msg
        return summary
    except Exception as exc:
        _job_update(job_uuid, status="failed", finished_at=datetime.now().replace(microsecond=0), message=f"Gagal: {exc}\n{traceback.format_exc()[-1500:]}")
        raise


def _process_product(p, series: pd.DataFrame, job_type: str, job_id, run_ts, cfg: Config, holidays, promos, on_order: float,
                     velocity: float, fast_thr: float, slow_thr: float) -> dict:
    out = {"trained": 0, "forecasted": 0, "skipped": 0}
    movement = "dead" if velocity == 0 else ("fast" if velocity >= fast_thr else ("slow" if velocity <= slow_thr else "medium"))

    if series.empty or series["qty"].sum() <= 0:
        # Tidak ada riwayat penjualan → tidak membuat prediksi palsu; rekomendasi hanya dari stok minimum.
        out["skipped"] = 1
        if job_type != "compare":
            _insert_recommendation_no_data(p, job_id, run_ts, on_order, movement)
        return out

    ref_price = float(series["price"].median()) or p.selling_price
    frame = add_price_ratio(series, ref_price)
    exog = frame[EXOG_COLS]
    y = frame["qty_clean"].to_numpy(float)
    actual = frame["qty"].to_numpy(float)
    mask = frame["in_stock"].to_numpy(float) > 0
    n = len(y)
    dhash = _hash_series(frame.index, y)
    trend_pct = None
    if n >= 56:
        recent, prior = actual[-28:].mean(), actual[-56:-28].mean()
        trend_pct = ((recent - prior) / prior * 100) if prior > 0 else None
    trend = None if trend_pct is None else ("up" if trend_pct > 10 else ("down" if trend_pct < -10 else "flat"))

    selected_model: Forecaster | None = None
    selected_type, sigma, quality, note = None, None, "ok", ""

    if job_type in ("train", "retrain", "compare"):
        cands, quality, note = candidate_models(n, y, cfg)
        origins = rolling_origins(n, cfg.test_days, cfg.folds, min_train=max(14, cfg.min_history if quality == "ok" else 14))
        results = []
        for cls in cands:
            row = {"model_type": cls.name, "status": "ok", "status_message": note or None, "metrics": None}
            try:
                if quality == "insufficient" or not origins:
                    row["status_message"] = (note or "") + " Tidak cukup data untuk periode uji."
                else:
                    row["metrics"] = evaluate_model(cls, y, actual, mask, exog, origins, cfg)
            except Exception as exc:
                row["status"], row["status_message"] = "failed", f"{type(exc).__name__}: {exc}"[:250]
            results.append(row)
        ok = [r for r in results if r["status"] == "ok" and r["metrics"]]
        best = min(ok, key=lambda r: (round(r["metrics"]["mae"], 6), SIMPLICITY.get(r["model_type"], 9))) if ok else \
            next((r for r in results if r["status"] == "ok"), None)
        if best is None:
            best = {"model_type": "moving_average", "status": "ok", "metrics": None, "status_message": "fallback"}
            results.append(best)

        run_ids = {}
        train_start, train_end = frame.index[0].date(), frame.index[-1].date()
        test_start = test_end = None
        if origins:
            test_start, test_end = frame.index[origins[0][0]].date(), frame.index[origins[-1][1] - 1].date()
        cls_map = {c.name: c for c in available_models(True)}
        cls_map.setdefault("moving_average", MovingAverage)

        artifact = None
        if job_type != "compare":
            selected_model = _instantiate(cls_map[best["model_type"]], cfg).fit(y, exog)  # refit pada seluruh data
            artifact = selected_model.save(settings.model_dir / str(p.id) / f"{best['model_type']}-{run_ts:%Y%m%d%H%M%S}")
            selected_type = best["model_type"]
            sigma = best["metrics"]["rmse"] if best["metrics"] else float(np.std(y[-28:]))
            out["trained"] = 1

        with engine().begin() as c:
            if job_type != "compare":
                c.execute(text("UPDATE ai_model_runs SET is_selected = 0 WHERE product_id = :p"), {"p": p.id})
            for r in results:
                m = r["metrics"] or {}
                is_sel = job_type != "compare" and r is best
                params = {"mode": job_type, "quality": quality, "folds": m.get("folds"), "test_days": cfg.test_days,
                          "versions": _versions(), **(selected_model.params() if is_sel and selected_model else {})}
                res = c.execute(text("""
                    INSERT INTO ai_model_runs (ai_job_id, product_id, model_type, model_version, train_start, train_end, test_start, test_end,
                        n_observations, mae, rmse, mape, smape, is_selected, status, status_message, params, data_hash, random_seed, artifact_path,
                        test_actual, test_predicted, created_at, updated_at)
                    VALUES (:job, :p, :t, :v, :ts, :te, :xs, :xe, :n, :mae, :rmse, :mape, :smape, :sel, :st, :sm, :params, :h, :seed, :art,
                        :ta, :tp, :now, :now)"""), {
                    "job": job_id, "p": p.id, "t": r["model_type"], "v": f"{r['model_type']}-{run_ts:%Y%m%d%H%M%S}",
                    "ts": train_start, "te": train_end, "xs": test_start, "xe": test_end, "n": n,
                    "mae": m.get("mae"), "rmse": m.get("rmse"), "mape": m.get("mape"), "smape": m.get("smape"),
                    "sel": 1 if is_sel else 0, "st": r["status"], "sm": r.get("status_message"), "params": json.dumps(params, default=str),
                    "h": dhash, "seed": settings.seed, "art": artifact if is_sel else None,
                    "ta": json.dumps(m.get("test_actual")) if m else None, "tp": json.dumps(m.get("test_predicted")) if m else None, "now": run_ts})
                run_ids[r["model_type"]] = res.lastrowid
        if job_type == "compare":
            return out
        out["model"] = selected_type
        run_id = run_ids.get(selected_type)
    else:  # predict: pakai model terpilih terakhir, perbarui dengan data terbaru
        with engine().connect() as c:
            run = c.execute(text("""SELECT id, model_type, rmse, artifact_path, params FROM ai_model_runs
                                    WHERE product_id = :p AND is_selected = 1 ORDER BY id DESC LIMIT 1"""), {"p": p.id}).mappings().first()
        if run and run["artifact_path"]:
            try:
                selected_model = Forecaster.load(run["artifact_path"])
                selected_type = run["model_type"]
                if selected_type in ("moving_average", "exp_smoothing"):
                    selected_model = _instantiate(type(selected_model), cfg).fit(y, exog)  # murah: fit ulang
                elif selected_type == "lstm":
                    selected_model.update_history(y, exog)
                else:
                    selected_model.update_history(y)
                sigma = float(run["rmse"]) if run["rmse"] is not None else float(np.std(y[-28:]))
                quality = (json.loads(run["params"] or "{}") or {}).get("quality", "ok")
                run_id = run["id"]
            except Exception as exc:
                log.warning("Model produk %s tidak dapat dimuat (%s), memakai baseline.", p.id, exc)
                selected_model = None
        if selected_model is None:
            selected_model = MovingAverage(seed=settings.seed).fit(y, exog)
            selected_type, sigma, quality, run_id = "moving_average", float(np.std(y[-28:])), "limited", None
            note = "Belum ada model terlatih — memakai baseline Moving Average. Jalankan Train Model."
        out["model"] = selected_type

    # ---- prediksi 30 hari ke depan
    fx = add_price_ratio(D.future_exog(p, frame.index[-1], HORIZON, holidays, promos), ref_price)[EXOG_COLS]
    forecast = np.clip(selected_model.predict(HORIZON, fx), 0, None)
    sigma = float(sigma or 0.0)
    rec = recommend(p, forecast, sigma, on_order, cfg.service_level, cfg.review, cfg.lead_default)
    expl = explain(rec, MODEL_LABELS.get(selected_type, selected_type), quality) + (f" {note}" if note else "")
    with engine().begin() as c:
        c.execute(text("""INSERT INTO ai_forecasts (ai_job_id, ai_model_run_id, product_id, model_type, forecast_date, predicted_qty, lower_qty, upper_qty, generated_at)
                          VALUES (:j, :r, :p, :t, :d, :q, :lo, :hi, :g)"""),
                  [{"j": job_id, "r": run_id, "p": p.id, "t": selected_type, "d": d.date(), "q": round(float(v), 3),
                    "lo": round(max(0.0, float(v) - 1.2816 * sigma), 3), "hi": round(float(v) + 1.2816 * sigma, 3), "g": run_ts}
                   for d, v in zip(fx.index, forecast)])
        c.execute(text("""INSERT INTO ai_recommendations (ai_job_id, product_id, model_type, generated_at, forecast_7d, forecast_14d, forecast_30d,
                avg_daily_demand, demand_std, lead_time_days, review_period_days, safety_stock, reorder_point, stock_on_hand, on_order_qty,
                recommended_qty, days_of_cover, movement_class, trend, trend_pct, stockout_risk, overstock, data_quality, explanation)
                VALUES (:j, :p, :t, :g, :f7, :f14, :f30, :avg, :std, :lt, :rv, :ss, :rop, :oh, :oo, :q, :dc, :mc, :tr, :tp, :sr, :os, :dq, :ex)"""), {
            "j": job_id, "p": p.id, "t": selected_type, "g": run_ts, "f7": rec["forecast_7d"], "f14": rec["forecast_14d"], "f30": rec["forecast_30d"],
            "avg": rec["avg_daily_demand"], "std": rec["demand_std"], "lt": rec["lead_time_days"], "rv": rec["review_period_days"],
            "ss": rec["safety_stock"], "rop": rec["reorder_point"], "oh": rec["stock_on_hand"], "oo": rec["on_order_qty"], "q": rec["recommended_qty"],
            "dc": rec["days_of_cover"], "mc": movement, "tr": trend, "tp": round(trend_pct, 2) if trend_pct is not None else None,
            "sr": 1 if rec["stockout_risk"] else 0, "os": 1 if rec["overstock"] else 0, "dq": quality, "ex": expl})
    out["forecasted"] = 1
    return out


def _insert_recommendation_no_data(p, job_id, run_ts, on_order: float, movement: str):
    q = max(0.0, p.min_stock - p.stock - on_order)
    if q > 0:
        q = max(q, p.min_order_qty)
    with engine().begin() as c:
        c.execute(text("""INSERT INTO ai_recommendations (ai_job_id, product_id, model_type, generated_at, lead_time_days, review_period_days,
                stock_on_hand, on_order_qty, recommended_qty, movement_class, stockout_risk, overstock, data_quality, explanation)
                VALUES (:j, :p, 'none', :g, :lt, 0, :oh, :oo, :q, :mc, :sr, 0, 'insufficient', :ex)"""), {
            "j": job_id, "p": p.id, "g": run_ts, "lt": int(p.lead_time_days or p.supplier_lead_time or 0), "oh": max(0.0, p.stock), "oo": on_order,
            "q": q, "mc": movement, "sr": 1 if p.stock <= 0 else 0,
            "ex": "Belum ada riwayat penjualan sehingga AI tidak membuat prediksi. Rekomendasi hanya berdasarkan stok minimum."})


def _versions() -> dict:
    import sklearn
    import statsmodels
    v = {"numpy": np.__version__, "pandas": pd.__version__, "sklearn": sklearn.__version__, "statsmodels": statsmodels.__version__}
    try:
        import tensorflow as tf  # noqa
        v["tensorflow"] = tf.__version__
    except Exception:
        pass
    return v
