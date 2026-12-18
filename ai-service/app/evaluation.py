"""Metrik evaluasi & validasi time-series (rolling origin, tanpa pengacakan waktu)."""
from __future__ import annotations

import numpy as np


def mae(actual, pred) -> float:
    a, p = np.asarray(actual, float), np.asarray(pred, float)
    return float(np.mean(np.abs(a - p))) if len(a) else float("nan")


def rmse(actual, pred) -> float:
    a, p = np.asarray(actual, float), np.asarray(pred, float)
    return float(np.sqrt(np.mean((a - p) ** 2))) if len(a) else float("nan")


def mape(actual, pred) -> float | None:
    """MAPE (%) dihitung HANYA pada hari dengan aktual > 0 (menghindari pembagian dengan nol).
    Mengembalikan None bila tidak ada hari dengan aktual > 0."""
    a, p = np.asarray(actual, float), np.asarray(pred, float)
    m = a > 0
    if not m.any():
        return None
    return float(np.mean(np.abs((a[m] - p[m]) / a[m])) * 100)


def smape(actual, pred) -> float | None:
    """Symmetric MAPE (%), terdefinisi walau aktual bernilai nol (0/0 dianggap 0)."""
    a, p = np.asarray(actual, float), np.asarray(pred, float)
    denom = np.abs(a) + np.abs(p)
    with np.errstate(divide="ignore", invalid="ignore"):
        r = np.where(denom == 0, 0.0, 2 * np.abs(a - p) / denom)
    return float(np.mean(r) * 100) if len(a) else None


def rolling_origins(n: int, test_days: int, folds: int, min_train: int) -> list[tuple[int, int]]:
    """Daftar (awal_uji, akhir_uji) — data latih selalu [0, awal_uji). Fold terakhir = data paling baru."""
    out = []
    for k in range(folds, 0, -1):
        start = n - k * test_days
        if start >= min_train:
            out.append((start, start + test_days))
    return out
