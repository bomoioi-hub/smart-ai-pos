import math

import numpy as np

from app.data import ProductInfo
from app.recommend import recommend


def product(**kw):
    base = dict(id=1, name="X", category_id=1, subcategory_id=None, selling_price=1000, purchase_price=700, stock=20, min_stock=5, max_stock=0,
                safety_stock=None, min_order_qty=1, lead_time_days=3, supplier_lead_time=None, allow_decimal=False)
    base.update(kw)
    return ProductInfo(**base)


def test_reorder_point_equals_lead_time_demand_plus_safety_stock():
    r = recommend(product(), np.full(30, 10.0), sigma=4.0, on_order=0, service_level=0.95, review_days=7, default_lead=3)
    ss = 1.6449 * 4.0 * math.sqrt(3)
    assert abs(r["safety_stock"] - round(ss, 3)) < 1e-6
    assert abs(r["reorder_point"] - round(30 + ss, 3)) < 1e-6
    # pesan = kebutuhan (3+7) hari + SS − stok, dibulatkan ke atas
    assert r["recommended_qty"] == math.ceil(100 + ss - 20)
    assert r["stockout_risk"] is True  # stok 20 < kebutuhan lead time 30


def test_on_order_and_moq_and_manual_safety_stock():
    r = recommend(product(stock=90, safety_stock=5, min_order_qty=24), np.full(30, 10.0), sigma=99, on_order=10, service_level=0.95, review_days=7, default_lead=3)
    assert r["safety_stock"] == 5                      # override manual dipakai
    assert r["recommended_qty"] == 24                  # 105 − 100 = 5 → MOQ 24


def test_no_order_when_stock_sufficient_and_overstock_flag():
    r = recommend(product(stock=1000, max_stock=200), np.full(30, 2.0), sigma=1, on_order=0, service_level=0.95, review_days=7, default_lead=3)
    assert r["recommended_qty"] == 0 and r["overstock"] is True and r["days_of_cover"] == 500


def test_max_stock_cap_and_supplier_lead_time_fallback():
    r = recommend(product(stock=0, max_stock=50, lead_time_days=None, supplier_lead_time=5), np.full(30, 10.0), sigma=0, on_order=0,
                  service_level=0.95, review_days=7, default_lead=3)
    assert r["lead_time_days"] == 5
    assert r["recommended_qty"] == 50                  # dibatasi stok maksimum (ROP 50 ≤ maks 50)
