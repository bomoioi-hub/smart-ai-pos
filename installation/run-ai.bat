@echo off
REM Menyalakan layanan AI (FastAPI) di http://127.0.0.1:8001 — biarkan jendela ini terbuka.
cd /d "%~dp0..\ai-service"
if not exist .venv\Scripts\python.exe (echo Jalankan setup-ai.bat terlebih dahulu. & pause & exit /b 1)
title SMARTMART AI Service
.venv\Scripts\python.exe -m uvicorn app.main:app --host 127.0.0.1 --port 8001
pause
