from fastapi.testclient import TestClient

from app import main
from app.config import settings


def test_health_endpoint_reports_capabilities():
    r = TestClient(main.app).get("/health")
    assert r.status_code == 200
    body = r.json()
    assert {"status", "tensorflow", "xgboost", "database"} <= body.keys()


def test_jobs_require_token(monkeypatch):
    monkeypatch.setattr(main, "settings", settings)
    object.__setattr__(settings, "token", "rahasia")
    client = TestClient(main.app)
    assert client.post("/jobs", json={"type": "predict"}).status_code == 401
    assert client.post("/jobs", json={"type": "hapus-semua"}, headers={"X-AI-Token": "rahasia"}).status_code == 422
    assert client.get("/jobs/abc", headers={"X-AI-Token": "salah"}).status_code == 401
