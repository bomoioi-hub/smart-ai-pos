"""Rekayasa fitur untuk model ML (Random Forest / XGBoost) dan LSTM.

Semua fitur hanya memakai informasi masa lalu (lag) atau informasi masa depan
yang memang sudah diketahui sebelumnya (kalender, hari libur, promosi terjadwal, harga),
sehingga tidak ada kebocoran data (data leakage).
"""
from __future__ import annotations

import numpy as np
import pandas as pd

LAGS = (1, 2, 3, 7, 14, 28)
EXOG = ["promo", "holiday", "pre_holiday", "price_ratio"]
ML_FEATURES = [f"lag_{l}" for l in LAGS] + ["roll_mean_7", "roll_mean_28", "roll_std_7", "dow", "dom", "month", "payday"] + EXOG


def calendar(index: pd.DatetimeIndex) -> pd.DataFrame:
    cal = pd.DataFrame(index=index)
    cal["dow"] = index.day_of_week.astype(float)
    cal["dom"] = index.day.astype(float)
    cal["month"] = index.month.astype(float)
    cal["payday"] = ((index.day >= 25) | (index.day <= 3)).astype(float)
    cal["dow_sin"] = np.sin(2 * np.pi * index.day_of_week / 7)
    cal["dow_cos"] = np.cos(2 * np.pi * index.day_of_week / 7)
    cal["mon_sin"] = np.sin(2 * np.pi * (index.month - 1) / 12)
    cal["mon_cos"] = np.cos(2 * np.pi * (index.month - 1) / 12)
    return cal


def add_price_ratio(df: pd.DataFrame, ref_price: float) -> pd.DataFrame:
    df = df.copy()
    df["price_ratio"] = (df["price"] / ref_price) if ref_price > 0 else 1.0
    return df


def ml_row(history: np.ndarray, exog_row: pd.Series, when: pd.Timestamp) -> dict:
    """Satu baris fitur untuk memprediksi hari `when` dari riwayat `history` (sampai hari sebelumnya)."""
    n = len(history)
    row = {f"lag_{l}": (history[-l] if n >= l else (history.mean() if n else 0.0)) for l in LAGS}
    last7 = history[-7:] if n else np.array([0.0])
    last28 = history[-28:] if n else np.array([0.0])
    row["roll_mean_7"] = float(np.mean(last7))
    row["roll_mean_28"] = float(np.mean(last28))
    row["roll_std_7"] = float(np.std(last7))
    row["dow"] = float(when.day_of_week)
    row["dom"] = float(when.day)
    row["month"] = float(when.month)
    row["payday"] = float(when.day >= 25 or when.day <= 3)
    for c in EXOG:
        row[c] = float(exog_row[c])
    return row


def ml_matrix(y: np.ndarray, exog: pd.DataFrame, min_history: int = 28) -> tuple[pd.DataFrame, np.ndarray]:
    """Matriks latih supervised (fitur hari t dari data ≤ t-1, target y[t])."""
    rows, targets = [], []
    for t in range(min_history, len(y)):
        rows.append(ml_row(y[:t], exog.iloc[t], exog.index[t]))
        targets.append(y[t])
    return pd.DataFrame(rows, columns=ML_FEATURES), np.asarray(targets, dtype=float)


LSTM_FEATURES = ["y_lag1", "dow_sin", "dow_cos", "mon_sin", "mon_cos", "payday", "promo", "holiday", "pre_holiday", "price_ratio"]


def lstm_frame(y_scaled: np.ndarray, exog: pd.DataFrame) -> np.ndarray:
    """Matriks per hari: [y hari sebelumnya, fitur kalender & eksogen hari itu]."""
    cal = calendar(exog.index)
    y_lag1 = np.concatenate([[y_scaled[0] if len(y_scaled) else 0.0], y_scaled[:-1]]) if len(y_scaled) else np.zeros(len(exog))
    mat = np.column_stack([
        y_lag1[: len(exog)], cal["dow_sin"], cal["dow_cos"], cal["mon_sin"], cal["mon_cos"], cal["payday"],
        exog["promo"], exog["holiday"], exog["pre_holiday"], exog["price_ratio"],
    ])
    return mat.astype("float32")
