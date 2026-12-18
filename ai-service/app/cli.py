"""Menjalankan pipeline tanpa HTTP:  python -m app.cli train|retrain|predict|compare [product_id ...]"""
import sys
import uuid

from sqlalchemy import text

from .db import engine
from .pipeline import run_job

if __name__ == "__main__":
    kind = sys.argv[1] if len(sys.argv) > 1 else "predict"
    ids = [int(x) for x in sys.argv[2:]] or None
    ju = str(uuid.uuid4())
    with engine().begin() as c:
        c.execute(text("INSERT INTO ai_jobs (job_uuid, type, status, params, created_at, updated_at) VALUES (:u, :t, 'queued', '{\"source\":\"cli\"}', NOW(), NOW())"), {"u": ju, "t": kind})
    print(run_job(ju, kind, ids))
