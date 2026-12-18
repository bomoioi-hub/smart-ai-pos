"""Perhitungan kebutuhan stok dari hasil prediksi.

Kebijakan: periodic review, order-up-to (s, S)
    L   = lead time (hari)                  R = periode review (hari)
    d̂   = prediksi permintaan harian        σ = galat harian model (RMSE validasi)
    SS  = z · σ · √L                         (safety stock; bisa ditimpa manual per produk)
    ROP = Σ d̂ selama L + SS                  (Reorder Point = permintaan selama lead time + safety stock)
    IP  = stok tersedia + barang dalam perjalanan (PO disetujui belum diterima)
    Q   = max(0, Σ d̂ selama (L+R) + SS − IP) → dibulatkan & disesuaikan MOQ

AI TIDAK pernah membuat pembelian otomatis — hasilnya hanya rekomendasi yang
harus diajukan & disetujui pengguna berwenang.
"""
from __future__ import annotations

import math

import numpy as np

Z = {0.90: 1.2816, 0.95: 1.6449, 0.975: 1.96, 0.99: 2.3263}


def horizon_sum(forecast: np.ndarray, days: int) -> float:
    if days <= len(forecast):
        return float(np.sum(forecast[:days]))
    extra = days - len(forecast)
    return float(np.sum(forecast) + extra * (np.mean(forecast[-7:]) if len(forecast) else 0.0))


def recommend(product, forecast: np.ndarray, sigma: float, on_order: float, service_level: float,
              review_days: int, default_lead: int) -> dict:
    lead = int(product.lead_time_days or product.supplier_lead_time or default_lead)
    z = Z.get(round(service_level, 3), 1.6449)
    avg = float(np.mean(forecast[:30])) if len(forecast) else 0.0
    d_lead = horizon_sum(forecast, lead)
    d_protect = horizon_sum(forecast, lead + review_days)
    ss = float(product.safety_stock) if product.safety_stock is not None else z * max(sigma, 0.0) * math.sqrt(max(1, lead))
    rop = d_lead + ss
    on_hand = max(0.0, float(product.stock))
    ip = on_hand + on_order
    target = d_protect + ss
    q = max(0.0, target - ip)
    notes = []
    if q > 0:
        if q < product.min_order_qty:
            q = product.min_order_qty
            notes.append(f"dibulatkan ke MOQ {product.min_order_qty:g}")
        if product.max_stock and product.max_stock > 0 and ip + q > product.max_stock and product.max_stock >= rop:
            capped = max(product.min_order_qty, product.max_stock - ip)
            if capped < q:
                q = capped
                notes.append(f"dibatasi stok maksimum {product.max_stock:g}")
        if not product.allow_decimal:
            q = float(math.ceil(q))
    days_cover = on_hand / avg if avg > 0 else None
    return {
        "forecast_7d": horizon_sum(forecast, 7), "forecast_14d": horizon_sum(forecast, 14), "forecast_30d": horizon_sum(forecast, 30),
        "avg_daily_demand": avg, "demand_std": float(sigma), "lead_time_days": lead, "review_period_days": review_days,
        "safety_stock": round(ss, 3), "reorder_point": round(rop, 3), "stock_on_hand": on_hand, "on_order_qty": on_order,
        "recommended_qty": round(q, 3), "days_of_cover": round(days_cover, 2) if days_cover is not None else None,
        "stockout_risk": bool(on_hand <= 0 or on_hand < d_lead),
        "overstock": bool(avg > 0 and on_hand > avg * 60 and (not product.max_stock or on_hand > product.max_stock)) or bool(avg == 0 and on_hand > max(product.max_stock, 0) > 0),
        "notes": notes,
    }


def explain(rec: dict, model_label: str, quality: str) -> str:
    parts = [f"Model {model_label}: rata-rata permintaan ≈ {rec['avg_daily_demand']:.2f}/hari."]
    parts.append(f"Lead time {rec['lead_time_days']} hari → kebutuhan selama lead time {rec['reorder_point'] - rec['safety_stock']:.1f} + safety stock {rec['safety_stock']:.1f} = ROP {rec['reorder_point']:.1f}.")
    parts.append(f"Posisi stok {rec['stock_on_hand']:.1f} + dalam perjalanan {rec['on_order_qty']:.1f}.")
    if rec["recommended_qty"] > 0:
        parts.append(f"Disarankan memesan {rec['recommended_qty']:g} untuk menutup {rec['lead_time_days'] + rec['review_period_days']} hari ke depan" +
                     (f" ({'; '.join(rec['notes'])})" if rec["notes"] else "") + ".")
    else:
        parts.append("Belum perlu memesan.")
    if quality != "ok":
        parts.append("Catatan: data historis terbatas, prediksi memakai model baseline dan perlu ditinjau manual.")
    return " ".join(parts)
