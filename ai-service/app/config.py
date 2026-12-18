"""Konfigurasi layanan AI.

Urutan sumber nilai: variabel lingkungan → ai-service/.env → .env milik Laravel (folder induk).
Dengan begitu cukup satu file .env untuk Laravel dan layanan AI.
"""
from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent.parent


def _read_env(path: Path) -> dict[str, str]:
    values: dict[str, str] = {}
    if not path.is_file():
        return values
    for raw in path.read_text(encoding="utf-8", errors="ignore").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, _, val = line.partition("=")
        val = val.strip()
        if len(val) >= 2 and val[0] == val[-1] and val[0] in "\"'":
            val = val[1:-1]
        values[key.strip()] = val
    return values


_FILE_VALUES = {**_read_env(BASE_DIR.parent / ".env"), **_read_env(BASE_DIR / ".env")}


def env(key: str, default: str | None = None) -> str | None:
    return os.environ.get(key, _FILE_VALUES.get(key, default))


@dataclass(frozen=True)
class Settings:
    db_host: str = env("DB_HOST", "127.0.0.1") or "127.0.0.1"
    db_port: int = int(env("DB_PORT", "3306") or 3306)
    db_name: str = env("DB_DATABASE", "smartmart") or "smartmart"
    db_user: str = env("DB_USERNAME", "root") or "root"
    db_password: str = env("DB_PASSWORD", "") or ""
    token: str = env("AI_SERVICE_TOKEN", "") or ""
    host: str = env("AI_SERVICE_HOST", "127.0.0.1") or "127.0.0.1"
    port: int = int(env("AI_SERVICE_PORT", "8001") or 8001)
    model_dir: Path = Path(env("AI_MODEL_DIR", str(BASE_DIR / "models")) or BASE_DIR / "models")
    seed: int = int(env("AI_RANDOM_SEED", "42") or 42)

    @property
    def db_url(self) -> str:
        from urllib.parse import quote_plus
        return (f"mysql+pymysql://{quote_plus(self.db_user)}:{quote_plus(self.db_password)}"
                f"@{self.db_host}:{self.db_port}/{self.db_name}?charset=utf8mb4")


settings = Settings()
settings.model_dir.mkdir(parents=True, exist_ok=True)
