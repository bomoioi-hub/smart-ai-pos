import numpy as np

from app.evaluation import mae, mape, rmse, rolling_origins, smape


def test_mae_rmse():
    assert mae([1, 2, 3], [1, 2, 5]) == 2 / 3
    assert abs(rmse([0, 0], [3, 4]) - np.sqrt(12.5)) < 1e-9


def test_mape_ignores_zero_actuals_and_returns_none_when_all_zero():
    assert mape([0, 10, 20], [5, 11, 18]) == (0.1 + 0.1) / 2 * 100
    assert mape([0, 0, 0], [1, 2, 3]) is None


def test_smape_defined_with_zeros():
    assert smape([0, 0], [0, 0]) == 0.0
    assert smape([0], [5]) == 200.0


def test_rolling_origins_are_time_ordered_without_overlap():
    folds = rolling_origins(n=200, test_days=14, folds=2, min_train=28)
    assert folds == [(172, 186), (186, 200)]
    for start, end in folds:
        assert start >= 28 and end - start == 14   # data latih [0,start) selalu sebelum uji
    assert rolling_origins(n=40, test_days=14, folds=2, min_train=28) == []
