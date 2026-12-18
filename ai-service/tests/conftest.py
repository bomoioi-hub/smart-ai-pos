import sys
from pathlib import Path

import numpy as np
import pandas as pd
import pytest

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))


@pytest.fixture
def series():
    """Deret sintetis 240 hari: musiman mingguan + tren + promo, deterministik."""
    rng = np.random.default_rng(7)
    idx = pd.date_range("2025-01-01", periods=240, freq="D")
    dow = np.array([0.9, 0.9, 0.95, 1.0, 1.1, 1.35, 1.25])[idx.day_of_week]
    promo = np.zeros(len(idx)); promo[100:110] = 1; promo[180:190] = 1
    y = rng.poisson(20 * dow * (1 + 0.001 * np.arange(len(idx))) * (1 + 0.4 * promo)).astype(float)
    exog = pd.DataFrame({"promo": promo, "holiday": 0.0, "pre_holiday": 0.0, "price_ratio": 1.0}, index=idx)
    return y, exog
