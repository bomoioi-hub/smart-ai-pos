import numpy as np
import pandas as pd
import pytest

from app.evaluation import mae
from app.features import ml_matrix, ml_row
from app.models import ExpSmoothing, HAS_XGB, LSTMForecaster, MovingAverage, RandomForest, XGBoost, has_tensorflow

H = 14


@pytest.mark.parametrize("cls", [MovingAverage, ExpSmoothing, RandomForest] + ([XGBoost] if HAS_XGB else []))
def test_models_fit_predict_nonnegative(series, cls):
    y, exog = series
    m = cls(seed=1).fit(y[:-H], exog.iloc[:-H])
    pred = m.predict(H, exog.iloc[-H:])
    assert pred.shape == (H,) and np.all(pred >= 0) and np.all(np.isfinite(pred))


def test_seasonal_models_beat_flat_average_on_clean_weekly_pattern():
    """Pada pola mingguan yang jelas (noise kecil), model musiman/ML harus mengalahkan rata-rata datar.
    Pada data sangat berisik hal ini TIDAK dijamin — karena itu pipeline memilih model terbaik per produk."""
    idx = pd.date_range("2025-01-01", periods=200, freq="D")
    rng = np.random.default_rng(1)
    y = 20 * np.array([0.7, 0.8, 0.9, 1.0, 1.2, 1.6, 1.5])[idx.day_of_week] + rng.normal(0, 0.5, len(idx))
    exog = pd.DataFrame({"promo": 0.0, "holiday": 0.0, "pre_holiday": 0.0, "price_ratio": 1.0}, index=idx)
    flat = mae(y[-H:], MovingAverage(seed=1, window=28).fit(y[:-H], exog.iloc[:-H]).predict(H, exog.iloc[-H:]))
    for cls in (ExpSmoothing, RandomForest):
        err = mae(y[-H:], cls(seed=1).fit(y[:-H], exog.iloc[:-H]).predict(H, exog.iloc[-H:]))
        assert err < flat * 0.5, f"{cls.__name__} {err:.2f} vs flat {flat:.2f}"


def test_ml_features_use_only_past_values(series):
    y, exog = series
    row_a = ml_row(y[:100], exog.iloc[100], exog.index[100])
    y2 = y.copy(); y2[100:] = 9999  # mengubah masa depan tidak boleh mengubah fitur hari ke-100
    row_b = ml_row(y2[:100], exog.iloc[100], exog.index[100])
    assert row_a == row_b
    X, t = ml_matrix(y, exog)
    assert X.iloc[0]["lag_1"] == y[27] and t[0] == y[28]


def test_training_never_sees_test_period(series):
    y, exog = series
    a = RandomForest(seed=3).fit(y[:-H], exog.iloc[:-H]).predict(H, exog.iloc[-H:])
    y_leak = y.copy(); y_leak[-H:] *= 10
    b = RandomForest(seed=3).fit(y_leak[:-H], exog.iloc[:-H]).predict(H, exog.iloc[-H:])
    assert np.allclose(a, b)


@pytest.mark.skipif(not has_tensorflow(), reason="TensorFlow tidak terpasang")
def test_lstm_is_reproducible_and_scaler_uses_train_only(series):
    y, exog = series
    a = LSTMForecaster(seed=11, epochs=8).fit(y[:-H], exog.iloc[:-H])
    b = LSTMForecaster(seed=11, epochs=8).fit(y[:-H], exog.iloc[:-H])
    pa, pb = a.predict(H, exog.iloc[-H:]), b.predict(H, exog.iloc[-H:])
    assert np.allclose(pa, pb, atol=1e-4)
    assert a.scale == pytest.approx(max(1.0, np.percentile(y[:-H], 99) * 1.2))
    assert pa.shape == (H,) and np.all(pa >= 0)


@pytest.mark.skipif(not has_tensorflow(), reason="TensorFlow tidak terpasang")
def test_lstm_save_and_load(tmp_path, series):
    y, exog = series
    m = LSTMForecaster(seed=5, epochs=4).fit(y, exog)
    path = m.save(tmp_path / "lstm-test")
    loaded = LSTMForecaster.load_keras(path).update_history(y, exog)
    fut = pd.DataFrame({"promo": 0.0, "holiday": 0.0, "pre_holiday": 0.0, "price_ratio": 1.0},
                       index=pd.date_range(exog.index[-1] + pd.Timedelta(days=1), periods=7))
    assert np.allclose(m.predict(7, fut), loaded.predict(7, fut), atol=1e-4)


def test_lstm_refuses_too_little_data():
    if not has_tensorflow():
        pytest.skip("TensorFlow tidak terpasang")
    idx = pd.date_range("2025-01-01", periods=50)
    exog = pd.DataFrame({"promo": 0.0, "holiday": 0.0, "pre_holiday": 0.0, "price_ratio": 1.0}, index=idx)
    with pytest.raises(ValueError):
        LSTMForecaster(epochs=2).fit(np.ones(50), exog)
