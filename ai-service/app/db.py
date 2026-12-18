"""Akses database MySQL/MariaDB yang sama dengan aplikasi Laravel."""
from __future__ import annotations

from functools import lru_cache

from sqlalchemy import create_engine, text
from sqlalchemy.engine import Engine

from .config import settings


@lru_cache(maxsize=1)
def engine() -> Engine:
    return create_engine(settings.db_url, pool_pre_ping=True, pool_recycle=1800, future=True)


def app_settings() -> dict[str, str]:
    """Baca tabel settings Laravel (parameter AI diatur dari dashboard)."""
    with engine().connect() as c:
        rows = c.execute(text("SELECT `key`, `value` FROM settings WHERE `key` LIKE :p"), {"p": "ai%"}).all()
    return {k: v for k, v in rows if v is not None}
