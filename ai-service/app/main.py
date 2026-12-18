"""FastAPI — REST API layanan AI (dipanggil oleh Laravel, hanya dari localhost/LAN tepercaya).

Endpoint
    GET  /health                 status layanan, versi pustaka, ketersediaan TensorFlow/XGBoost, koneksi DB
    POST /jobs                   jalankan job: train | retrain | predict | compare  (berjalan di latar belakang)
    GET  /jobs/{job_uuid}        status job
    GET  /plots/product/{id}.png grafik aktual vs prediksi (matplotlib)

Keamanan: setiap permintaan (kecuali /health) wajib header X-AI-Token = AI_SERVICE_TOKEN.
"""
from __future__ import annotations

import logging
import threading
import uuid
from datetime import datetime

from fastapi import BackgroundTasks, Depends, FastAPI, Header, HTTPException
from fastapi.responses import Response
from pydantic import BaseModel, Field
from sqlalchemy import text

from . import __version__
from .config import settings
from .db import engine
from .models import HAS_XGB, has_tensorflow
from .pipeline import run_job
from .plots import product_plot

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s: %(message)s")
log = logging.getLogger("smartmart.ai")
app = FastAPI(title="SMARTMART AI Service", version=__version__)
_lock = threading.Lock()


def require_token(x_ai_token: str | None = Header(default=None)):
    if settings.token and x_ai_token != settings.token:
        raise HTTPException(status_code=401, detail="Token AI tidak valid")


class JobRequest(BaseModel):
    type: str = Field(pattern="^(train|retrain|predict|compare)$")
    job_uuid: str | None = None
    product_ids: list[int] | None = None
    user_id: int | None = None


@app.get("/health")
def health():
    db_ok, db_err = True, None
    try:
        with engine().connect() as c:
            c.execute(text("SELECT 1"))
    except Exception as exc:  # pragma: no cover
        db_ok, db_err = False, str(exc)[:200]
    import numpy, pandas, sklearn  # noqa: E401
    info = {"status": "ok" if db_ok else "degraded", "version": __version__, "database": db_ok, "database_error": db_err,
            "tensorflow": has_tensorflow(), "xgboost": HAS_XGB, "busy": _lock.locked(),
            "libraries": {"numpy": numpy.__version__, "pandas": pandas.__version__, "scikit-learn": sklearn.__version__}}
    if info["tensorflow"]:
        import tensorflow as tf
        info["libraries"]["tensorflow"] = tf.__version__
    return info


def _execute(job: JobRequest):
    if not _lock.acquire(blocking=False):
        _mark(job.job_uuid, "failed", "Job lain sedang berjalan. Coba lagi setelah selesai.")
        return
    try:
        run_job(job.job_uuid, job.type, job.product_ids)
    except Exception as exc:
        log.exception("Job %s gagal: %s", job.job_uuid, exc)
    finally:
        _lock.release()


def _mark(job_uuid, status, message):
    with engine().begin() as c:
        c.execute(text("UPDATE ai_jobs SET status=:s, message=:m, finished_at=NOW(), updated_at=NOW() WHERE job_uuid=:u"), {"s": status, "m": message, "u": job_uuid})


@app.post("/jobs", dependencies=[Depends(require_token)])
def create_job(job: JobRequest, background: BackgroundTasks):
    if _lock.locked():
        raise HTTPException(status_code=409, detail="Masih ada job AI yang berjalan. Tunggu hingga selesai.")
    if not job.job_uuid:  # dipanggil langsung (mis. dari CLI) → buat baris ai_jobs sendiri
        job.job_uuid = str(uuid.uuid4())
        with engine().begin() as c:
            c.execute(text("INSERT INTO ai_jobs (job_uuid, type, status, params, user_id, created_at, updated_at) VALUES (:u, :t, 'queued', '{}', :usr, NOW(), NOW())"),
                      {"u": job.job_uuid, "t": job.type, "usr": job.user_id})
    background.add_task(_execute, job)
    return {"job_uuid": job.job_uuid, "status": "queued", "accepted_at": datetime.now().isoformat(timespec="seconds")}


@app.get("/jobs/{job_uuid}", dependencies=[Depends(require_token)])
def job_status(job_uuid: str):
    with engine().connect() as c:
        row = c.execute(text("SELECT job_uuid, type, status, total_products, processed_products, message, started_at, finished_at FROM ai_jobs WHERE job_uuid=:u"),
                        {"u": job_uuid}).mappings().first()
    if not row:
        raise HTTPException(status_code=404, detail="Job tidak ditemukan")
    return dict(row)


@app.get("/plots/product/{product_id}.png", dependencies=[Depends(require_token)])
def plot(product_id: int, days: int = 90):
    return Response(product_plot(product_id, max(30, min(days, 365))), media_type="image/png")
