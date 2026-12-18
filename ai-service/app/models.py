"""Model peramalan permintaan dengan antarmuka seragam:

    model.fit(y, exog)             # y: permintaan harian (np.ndarray), exog: DataFrame ber-index tanggal
    model.predict(horizon, fexog)  # fexog: eksogen masa depan (kalender, promo, harga)

Model:
- MovingAverage        : rata-rata bergerak; jendela (7/14/28) dipilih dengan validasi internal
- ExpSmoothing         : Holt-Winters aditif, musiman mingguan, tren teredam (statsmodels)
- RandomForest         : regresi pohon acak, peramalan rekursif dengan fitur lag & kalender
- XGBoost              : gradient boosting (bila pustaka tersedia)
- LSTM                 : jaringan LSTM (TensorFlow/Keras), jendela 28 hari, peramalan rekursif
"""
from __future__ import annotations

import json
import os
import random
import warnings
from pathlib import Path

import joblib
import numpy as np
import pandas as pd

from .features import LSTM_FEATURES, ML_FEATURES, lstm_frame, ml_matrix, ml_row

warnings.filterwarnings("ignore")

try:  # XGBoost opsional
    from xgboost import XGBRegressor  # type: ignore
    HAS_XGB = True
except Exception:  # pragma: no cover
    HAS_XGB = False


def _tf():
    """Impor TensorFlow secara malas (berat) dan atur determinisme."""
    os.environ.setdefault("TF_CPP_MIN_LOG_LEVEL", "3")
    os.environ.setdefault("TF_ENABLE_ONEDNN_OPTS", "0")
    import tensorflow as tf  # type: ignore
    return tf


def has_tensorflow() -> bool:
    try:
        _tf()
        return True
    except Exception:
        return False


class Forecaster:
    name = "base"
    label = "Base"

    def __init__(self, seed: int = 42):
        self.seed = seed

    def fit(self, y: np.ndarray, exog: pd.DataFrame) -> "Forecaster":
        raise NotImplementedError

    def predict(self, horizon: int, fexog: pd.DataFrame) -> np.ndarray:
        raise NotImplementedError

    def params(self) -> dict:
        return {}

    def save(self, path: Path) -> str:
        path.parent.mkdir(parents=True, exist_ok=True)
        joblib.dump(self, path.with_suffix(".joblib"))
        return str(path.with_suffix(".joblib"))

    @staticmethod
    def load(path: str) -> "Forecaster":
        if path.endswith(".keras"):
            return LSTMForecaster.load_keras(path)
        return joblib.load(path)


class MovingAverage(Forecaster):
    name, label = "moving_average", "Moving Average"

    def __init__(self, seed: int = 42, window: int | None = None):
        super().__init__(seed)
        self.window = window
        self.level = 0.0

    def fit(self, y, exog):
        y = np.asarray(y, dtype=float)
        if self.window is None:  # pilih jendela terbaik pada 14 hari terakhir data latih
            best, best_err = 7, np.inf
            for w in (7, 14, 28):
                if len(y) < w + 14:
                    continue
                preds = [y[t - w:t].mean() for t in range(len(y) - 14, len(y))]
                err = np.mean(np.abs(np.array(preds) - y[-14:]))
                if err < best_err:
                    best, best_err = w, err
            self.window = best
        self.level = float(np.mean(y[-self.window:])) if len(y) else 0.0
        return self

    def predict(self, horizon, fexog):
        return np.full(horizon, max(0.0, self.level))

    def params(self):
        return {"window": self.window}


class ExpSmoothing(Forecaster):
    name, label = "exp_smoothing", "Exponential Smoothing"

    def __init__(self, seed: int = 42):
        super().__init__(seed)
        self.result = None
        self.kind = None
        self.fallback = 0.0

    def fit(self, y, exog):
        from statsmodels.tsa.holtwinters import ExponentialSmoothing, SimpleExpSmoothing
        y = np.asarray(y, dtype=float)
        self.fallback = float(y[-7:].mean()) if len(y) else 0.0
        try:
            if len(y) >= 28 and y.std() > 0:
                self.result = ExponentialSmoothing(y + 1.0, trend="add", damped_trend=True, seasonal="add",
                                                   seasonal_periods=7, initialization_method="estimated").fit(optimized=True)
                self.kind = "holt_winters"
            elif len(y) >= 7:
                self.result = SimpleExpSmoothing(y + 1.0, initialization_method="estimated").fit()
                self.kind = "simple"
        except Exception:
            self.result, self.kind = None, "fallback_mean"
        return self

    def predict(self, horizon, fexog):
        if self.result is None:
            return np.full(horizon, max(0.0, self.fallback))
        return np.clip(np.asarray(self.result.forecast(horizon)) - 1.0, 0, None)

    def params(self):
        if self.result is None:
            return {"kind": self.kind or "fallback_mean"}
        p = {k: (float(v) if isinstance(v, (int, float, np.floating)) else None) for k, v in self.result.params.items()
             if k in ("smoothing_level", "smoothing_trend", "smoothing_seasonal", "damping_trend")}
        return {"kind": self.kind, **p}


class _RecursiveML(Forecaster):
    """Model ML satu-langkah dengan peramalan rekursif (prediksi dipakai sebagai lag)."""

    def _make(self):
        raise NotImplementedError

    def fit(self, y, exog):
        X, t = ml_matrix(np.asarray(y, dtype=float), exog, min_history=28)
        if len(X) < 20:
            raise ValueError("data latih terlalu sedikit untuk model ML")
        self.model = self._make()
        self.model.fit(X.values, t)
        self.history = np.asarray(y, dtype=float).copy()
        self.importance = dict(zip(ML_FEATURES, map(float, getattr(self.model, "feature_importances_", np.zeros(len(ML_FEATURES))))))
        return self

    def predict(self, horizon, fexog):
        hist = list(self.history)
        out = []
        for i in range(horizon):
            row = ml_row(np.asarray(hist), fexog.iloc[i], fexog.index[i])
            yhat = max(0.0, float(self.model.predict(np.array([[row[f] for f in ML_FEATURES]]))[0]))
            out.append(yhat)
            hist.append(yhat)
        return np.asarray(out)

    def update_history(self, y):
        self.history = np.asarray(y, dtype=float).copy()
        return self


class RandomForest(_RecursiveML):
    name, label = "random_forest", "Random Forest"

    def _make(self):
        from sklearn.ensemble import RandomForestRegressor
        return RandomForestRegressor(n_estimators=200, max_depth=10, min_samples_leaf=3, n_jobs=-1, random_state=self.seed)

    def params(self):
        top = sorted(self.importance.items(), key=lambda kv: -kv[1])[:5] if hasattr(self, "importance") else []
        return {"n_estimators": 200, "max_depth": 10, "min_samples_leaf": 3, "top_features": dict(top)}


class XGBoost(_RecursiveML):
    name, label = "xgboost", "XGBoost"

    def _make(self):
        return XGBRegressor(n_estimators=300, max_depth=4, learning_rate=0.05, subsample=0.9, colsample_bytree=0.9,
                            objective="reg:squarederror", random_state=self.seed, n_jobs=2, verbosity=0)

    def params(self):
        return {"n_estimators": 300, "max_depth": 4, "learning_rate": 0.05}


class LSTMForecaster(Forecaster):
    """LSTM univariat + eksogen. Scaler hanya di-fit pada data latih (tanpa kebocoran)."""
    name, label = "lstm", "LSTM"
    WINDOW = 28

    def __init__(self, seed: int = 42, units: int = 32, epochs: int = 60, batch_size: int = 32):
        super().__init__(seed)
        self.units, self.epochs, self.batch_size = units, epochs, batch_size
        self.scale = 1.0
        self.model = None
        self.history_scaled: np.ndarray | None = None
        self.history_exog: pd.DataFrame | None = None
        self.trained_epochs = 0
        self.val_loss = None

    def _set_seed(self, tf):
        os.environ["PYTHONHASHSEED"] = str(self.seed)
        random.seed(self.seed)
        np.random.seed(self.seed)
        tf.keras.utils.set_random_seed(self.seed)
        try:
            tf.config.experimental.enable_op_determinism()
        except Exception:
            pass

    def _sequences(self, frame: np.ndarray, y_scaled: np.ndarray):
        X, t = [], []
        for i in range(self.WINDOW, len(y_scaled)):
            X.append(frame[i - self.WINDOW + 1: i + 1])
            t.append(y_scaled[i])
        return np.asarray(X, dtype="float32"), np.asarray(t, dtype="float32")

    def fit(self, y, exog):
        tf = _tf()
        self._set_seed(tf)
        y = np.asarray(y, dtype=float)
        self.scale = float(max(1.0, np.percentile(y, 99) * 1.2))
        ys = (y / self.scale).astype("float32")
        frame = lstm_frame(ys, exog)
        X, t = self._sequences(frame, ys)
        if len(X) < 40:
            raise ValueError("data latih terlalu sedikit untuk LSTM")
        k = tf.keras
        model = k.Sequential([
            k.layers.Input(shape=(self.WINDOW, len(LSTM_FEATURES))),
            k.layers.LSTM(self.units),
            k.layers.Dropout(0.1),
            k.layers.Dense(16, activation="relu"),
            k.layers.Dense(1, activation="relu"),
        ])
        model.compile(optimizer=k.optimizers.Adam(learning_rate=0.005), loss=k.losses.Huber(delta=0.1))
        # validation_split mengambil bagian AKHIR data (urutan waktu) → validasi selalu setelah data latih.
        hist = model.fit(X, t, epochs=self.epochs, batch_size=self.batch_size, validation_split=0.15, shuffle=True, verbose=0,
                         callbacks=[k.callbacks.EarlyStopping(monitor="val_loss", patience=8, restore_best_weights=True)])
        self.model = model
        self.trained_epochs = len(hist.history["loss"])
        self.val_loss = float(min(hist.history.get("val_loss", [np.nan])))
        self.history_scaled = ys
        self.history_exog = exog.copy()
        return self

    def update_history(self, y, exog):
        self.history_scaled = (np.asarray(y, dtype=float) / self.scale).astype("float32")
        self.history_exog = exog.copy()
        return self

    def predict(self, horizon, fexog):
        ys = list(self.history_scaled)
        exog_all = pd.concat([self.history_exog, fexog[self.history_exog.columns]])
        n_hist = len(self.history_scaled)
        out = []
        for i in range(horizon):
            upto = n_hist + i + 1
            frame = lstm_frame(np.asarray(ys + [0.0], dtype="float32"), exog_all.iloc[:upto])
            seq = frame[-self.WINDOW:][None, ...]
            yhat = float(self.model(seq, training=False).numpy()[0, 0])
            yhat = max(0.0, yhat)
            ys.append(yhat)
            out.append(yhat * self.scale)
        return np.asarray(out)

    def params(self):
        return {"window": self.WINDOW, "units": self.units, "epochs_max": self.epochs, "epochs_trained": self.trained_epochs,
                "batch_size": self.batch_size, "scale": self.scale, "val_loss": self.val_loss, "features": LSTM_FEATURES}

    def save(self, path: Path) -> str:
        path.parent.mkdir(parents=True, exist_ok=True)
        kpath = path.with_suffix(".keras")
        self.model.save(kpath)
        meta = {"seed": self.seed, "units": self.units, "epochs": self.epochs, "batch_size": self.batch_size, "scale": self.scale,
                "trained_epochs": self.trained_epochs, "val_loss": self.val_loss}
        path.with_suffix(".json").write_text(json.dumps(meta))
        return str(kpath)

    @classmethod
    def load_keras(cls, kpath: str) -> "LSTMForecaster":
        tf = _tf()
        meta = json.loads(Path(kpath).with_suffix(".json").read_text())
        obj = cls(seed=meta["seed"], units=meta["units"], epochs=meta["epochs"], batch_size=meta["batch_size"])
        obj.scale = meta["scale"]
        obj.trained_epochs = meta.get("trained_epochs", 0)
        obj.val_loss = meta.get("val_loss")
        obj.model = tf.keras.models.load_model(kpath)
        return obj


def available_models(include_lstm: bool = True) -> list[type[Forecaster]]:
    models: list[type[Forecaster]] = [MovingAverage, ExpSmoothing, RandomForest]
    if HAS_XGB:
        models.append(XGBoost)
    if include_lstm and has_tensorflow():
        models.append(LSTMForecaster)
    return models


MODEL_LABELS = {"moving_average": "Moving Average", "exp_smoothing": "Exponential Smoothing", "random_forest": "Random Forest",
                "xgboost": "XGBoost", "lstm": "LSTM"}
