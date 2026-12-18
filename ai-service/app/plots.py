"""Visualisasi hasil (PNG) dengan Matplotlib — dipakai di halaman produk AI & laporan PDF."""
from __future__ import annotations

import io
import json

import matplotlib

matplotlib.use("Agg")
import matplotlib.dates as mdates  # noqa: E402
import matplotlib.pyplot as plt  # noqa: E402
import pandas as pd  # noqa: E402
from sqlalchemy import text  # noqa: E402

from .db import engine  # noqa: E402

PRIMARY, ACCENT, GREY = "#0f766e", "#f59e0b", "#94a3b8"


def product_plot(product_id: int, days: int = 90) -> bytes:
    with engine().connect() as c:
        name = c.execute(text("SELECT name FROM products WHERE id = :p"), {"p": product_id}).scalar() or f"Produk {product_id}"
        actual = pd.read_sql(text("""SELECT DATE(s.created_at) d, SUM(si.qty - si.returned_qty) q FROM sale_items si JOIN sales s ON s.id = si.sale_id
                                      WHERE si.product_id = :p AND s.status <> 'voided' AND s.created_at >= DATE_SUB(CURDATE(), INTERVAL :n DAY)
                                      GROUP BY DATE(s.created_at)"""), c, params={"p": product_id, "n": days})
        gen = c.execute(text("SELECT MAX(generated_at) FROM ai_forecasts WHERE product_id = :p"), {"p": product_id}).scalar()
        fc = pd.read_sql(text("SELECT forecast_date d, predicted_qty q, lower_qty lo, upper_qty hi, model_type FROM ai_forecasts WHERE product_id = :p AND generated_at = :g ORDER BY d"),
                         c, params={"p": product_id, "g": gen}) if gen else pd.DataFrame()
        run = c.execute(text("SELECT model_type, test_actual, test_predicted, mae, rmse FROM ai_model_runs WHERE product_id = :p AND is_selected = 1 ORDER BY id DESC LIMIT 1"),
                        {"p": product_id}).mappings().first()

    fig, ax = plt.subplots(figsize=(10, 3.6), dpi=110)
    if not actual.empty:
        idx = pd.date_range(end=pd.Timestamp.today().normalize() - pd.Timedelta(days=1), periods=days)
        s = actual.assign(d=pd.to_datetime(actual["d"])).set_index("d")["q"].astype(float).reindex(idx, fill_value=0)
        ax.plot(s.index, s.values, color=GREY, lw=1.2, label="Penjualan aktual")
        ax.plot(s.index, s.rolling(7, min_periods=1).mean(), color="#334155", lw=1.6, label="Rata-rata 7 hari")
    if run and run["test_predicted"]:
        tp = json.loads(run["test_predicted"])
        if tp and tp.get("dates"):
            ax.plot(pd.to_datetime(tp["dates"]), tp["values"], color=ACCENT, lw=1.6, ls="--", label=f"Prediksi periode uji ({run['model_type']})")
    if not fc.empty:
        d = pd.to_datetime(fc["d"])
        ax.plot(d, fc["q"].astype(float), color=PRIMARY, lw=2.2, label=f"Prediksi 30 hari ({fc['model_type'].iloc[0]})")
        ax.fill_between(d, fc["lo"].astype(float), fc["hi"].astype(float), color=PRIMARY, alpha=0.15, label="Interval ±80%")
    ax.set_title(name, fontsize=11, loc="left")
    ax.set_ylabel("Unit / hari")
    ax.grid(alpha=0.25)
    ax.xaxis.set_major_formatter(mdates.DateFormatter("%d/%m"))
    for sp in ("top", "right"):
        ax.spines[sp].set_visible(False)
    ax.legend(fontsize=8, loc="upper left", ncol=3, frameon=False)
    if run and run["mae"] is not None:
        ax.text(0.995, 0.97, f"MAE {float(run['mae']):.2f} · RMSE {float(run['rmse']):.2f}", transform=ax.transAxes, ha="right", va="top", fontsize=8, color="#475569")
    fig.tight_layout()
    buf = io.BytesIO()
    fig.savefig(buf, format="png")
    plt.close(fig)
    return buf.getvalue()
