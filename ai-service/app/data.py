"""Pengumpulan & praproses data untuk peramalan permintaan.

Keluaran utama: satu DataFrame harian per produk dengan kolom
    date, qty (terjual bersih retur), price, promo, holiday, pre_holiday,
    in_stock, qty_clean (permintaan terkoreksi stok habis)

Catatan metodologi
- Hari tanpa penjualan diisi 0 (missing value = tidak ada transaksi).
- Hari ketika stok awal ≤ 0 dianggap "tersensor": penjualan 0 bukan karena tidak
  ada permintaan, melainkan barang tidak tersedia. Nilainya diimputasi dari median
  bergulir 7 hari pada hari-hari yang stoknya tersedia (qty_clean). Model dilatih
  pada qty_clean agar tidak meremehkan permintaan.
"""
from __future__ import annotations

from dataclasses import dataclass, field
from datetime import date, timedelta

import numpy as np
import pandas as pd
from sqlalchemy import text

from .db import engine


@dataclass
class ProductInfo:
    id: int
    name: str
    category_id: int
    subcategory_id: int | None
    selling_price: float
    purchase_price: float
    stock: float
    min_stock: float
    max_stock: float
    safety_stock: float | None
    min_order_qty: float
    lead_time_days: int | None
    supplier_lead_time: int | None
    allow_decimal: bool
    created_at: date | None = None
    extra: dict = field(default_factory=dict)


def load_products(product_ids: list[int] | None = None) -> list[ProductInfo]:
    sql = """
        SELECT p.id, p.name, p.category_id, p.subcategory_id, p.selling_price, p.purchase_price, p.stock,
               p.min_stock, p.max_stock, p.safety_stock, p.min_order_qty, p.lead_time_days,
               s.lead_time_days AS supplier_lead_time, u.allow_decimal, DATE(p.created_at) AS created_at
        FROM products p
        JOIN units u ON u.id = p.unit_id
        LEFT JOIN suppliers s ON s.id = p.supplier_id
        WHERE p.deleted_at IS NULL AND p.is_active = 1
    """
    params: dict = {}
    if product_ids:
        sql += " AND p.id IN :ids"
        params["ids"] = tuple(product_ids)
    sql += " ORDER BY p.id"
    stmt = text(sql)
    if product_ids:
        from sqlalchemy import bindparam
        stmt = stmt.bindparams(bindparam("ids", expanding=True))
        params["ids"] = list(product_ids)
    with engine().connect() as c:
        rows = c.execute(stmt, params).mappings().all()
    return [ProductInfo(
        id=r["id"], name=r["name"], category_id=r["category_id"], subcategory_id=r["subcategory_id"],
        selling_price=float(r["selling_price"]), purchase_price=float(r["purchase_price"]), stock=float(r["stock"]),
        min_stock=float(r["min_stock"]), max_stock=float(r["max_stock"]),
        safety_stock=float(r["safety_stock"]) if r["safety_stock"] is not None else None,
        min_order_qty=float(r["min_order_qty"] or 1), lead_time_days=r["lead_time_days"],
        supplier_lead_time=r["supplier_lead_time"], allow_decimal=bool(r["allow_decimal"]), created_at=r["created_at"],
    ) for r in rows]


def load_daily_sales(end: date) -> pd.DataFrame:
    """Penjualan harian bersih retur per produk (transaksi void dikecualikan)."""
    sql = text("""
        SELECT si.product_id, DATE(s.created_at) AS d,
               SUM(si.qty - si.returned_qty) AS qty,
               SUM(si.line_total) / NULLIF(SUM(si.qty), 0) AS price,
               MAX(CASE WHEN si.promo_discount > 0 THEN 1 ELSE 0 END) AS promo
        FROM sale_items si JOIN sales s ON s.id = si.sale_id
        WHERE s.status <> 'voided' AND s.created_at < :end
        GROUP BY si.product_id, DATE(s.created_at)
    """)
    with engine().connect() as c:
        df = pd.read_sql(sql, c, params={"end": end.isoformat()})
    if df.empty:
        return pd.DataFrame(columns=["product_id", "d", "qty", "price", "promo"])
    df["d"] = pd.to_datetime(df["d"])
    df["qty"] = df["qty"].astype(float)
    df["price"] = df["price"].astype(float)
    return df


def load_daily_stock_net(end: date) -> pd.DataFrame:
    """Perubahan stok bersih per hari per produk (semua lokasi) dari kartu stok."""
    sql = text("""
        SELECT product_id, DATE(created_at) AS d, SUM(qty) AS net
        FROM stock_movements WHERE created_at < :end
        GROUP BY product_id, DATE(created_at)
    """)
    with engine().connect() as c:
        df = pd.read_sql(sql, c, params={"end": end.isoformat()})
    if not df.empty:
        df["d"] = pd.to_datetime(df["d"])
        df["net"] = df["net"].astype(float)
    return df


def load_holidays() -> set[pd.Timestamp]:
    with engine().connect() as c:
        rows = c.execute(text("SELECT date FROM holidays")).all()
    return {pd.Timestamp(r[0]) for r in rows}


def load_promotions() -> pd.DataFrame:
    sql = text("""
        SELECT p.id, p.scope, p.starts_at, p.ends_at, p.member_only, pi.product_id, pi.category_id
        FROM promotions p JOIN promotion_items pi ON pi.promotion_id = p.id
    """)
    with engine().connect() as c:
        df = pd.read_sql(sql, c)
    if not df.empty:
        df["starts_at"] = pd.to_datetime(df["starts_at"]).dt.normalize()
        df["ends_at"] = pd.to_datetime(df["ends_at"]).dt.normalize()
    return df


def load_on_order() -> dict[int, float]:
    """Barang sudah dipesan (PO disetujui / diterima sebagian) tetapi belum diterima."""
    sql = text("""
        SELECT poi.product_id, SUM(poi.qty_ordered - poi.qty_received) AS q
        FROM purchase_order_items poi JOIN purchase_orders po ON po.id = poi.purchase_order_id
        WHERE po.status IN ('approved', 'partially_received')
        GROUP BY poi.product_id
    """)
    with engine().connect() as c:
        return {int(r[0]): max(0.0, float(r[1])) for r in c.execute(sql).all()}


def promo_flags(product: ProductInfo, dates: pd.DatetimeIndex, promos: pd.DataFrame) -> np.ndarray:
    flags = np.zeros(len(dates), dtype=float)
    if promos.empty:
        return flags
    mask = ((promos["scope"] == "product") & (promos["product_id"] == product.id)) | (
        (promos["scope"] == "category") & (promos["category_id"].isin([product.category_id, product.subcategory_id])))
    for _, p in promos[mask].iterrows():
        flags[(dates >= p["starts_at"]) & (dates <= p["ends_at"])] = 1.0
    return flags


def build_series(product: ProductInfo, sales: pd.DataFrame, stock_net: pd.DataFrame, holidays: set,
                 promos: pd.DataFrame, end: date) -> pd.DataFrame:
    """Deret harian kontinu untuk satu produk, s.d. sehari sebelum `end`."""
    ps = sales[sales["product_id"] == product.id]
    sn = stock_net[stock_net["product_id"] == product.id] if not stock_net.empty else stock_net
    if ps.empty:
        return pd.DataFrame()
    start = ps["d"].min()
    if not sn.empty:
        start = min(start, sn["d"].min())
    idx = pd.date_range(start, pd.Timestamp(end) - pd.Timedelta(days=1), freq="D")
    df = pd.DataFrame(index=idx)
    df.index.name = "date"
    s = ps.set_index("d")
    df["qty"] = s["qty"].reindex(idx).fillna(0.0).clip(lower=0)
    df["price"] = s["price"].reindex(idx).ffill().bfill().fillna(product.selling_price)
    df["promo_sales"] = s["promo"].reindex(idx).fillna(0.0)

    # stok penutupan harian → stok awal hari = penutupan hari sebelumnya
    if not sn.empty:
        net = sn.set_index("d")["net"].reindex(idx).fillna(0.0)
        closing = net.cumsum()
        opening = closing.shift(1).fillna(0.0)
        df["in_stock"] = ((opening > 0) | (df["qty"] > 0)).astype(float)
    else:
        df["in_stock"] = 1.0

    df["promo"] = np.maximum(df["promo_sales"].values, promo_flags(product, idx, promos))
    df["holiday"] = [1.0 if d in holidays else 0.0 for d in idx]
    df["pre_holiday"] = [1.0 if (d + pd.Timedelta(days=1)) in holidays else 0.0 for d in idx]

    # Koreksi permintaan tersensor (stok habis)
    clean = df["qty"].where(df["in_stock"] > 0)
    fill = clean.rolling(7, min_periods=1).median().ffill().bfill()
    df["qty_clean"] = clean.fillna(fill).fillna(0.0)
    df.drop(columns=["promo_sales"], inplace=True)
    return df


def future_exog(product: ProductInfo, last_date: pd.Timestamp, horizon: int, holidays: set, promos: pd.DataFrame) -> pd.DataFrame:
    idx = pd.date_range(last_date + pd.Timedelta(days=1), periods=horizon, freq="D")
    df = pd.DataFrame(index=idx)
    df["price"] = product.selling_price
    df["promo"] = promo_flags(product, idx, promos)
    df["holiday"] = [1.0 if d in holidays else 0.0 for d in idx]
    df["pre_holiday"] = [1.0 if (d + pd.Timedelta(days=1)) in holidays else 0.0 for d in idx]
    df["in_stock"] = 1.0
    return df


def today() -> date:
    return date.today()


def yesterday() -> date:
    return date.today() - timedelta(days=1)
