@echo off
REM Menyiapkan Python virtual environment untuk layanan AI (cukup sekali; butuh internet saat instalasi saja).
cd /d "%~dp0..\ai-service"
where python >nul 2>&1 || (echo [GAGAL] Python 3.10-3.13 belum terpasang. Unduh dari python.org dan centang "Add python.exe to PATH". & pause & exit /b 1)
python -c "import sys; assert (3,10) <= sys.version_info[:2] <= (3,13), sys.version" || (echo [GAGAL] Gunakan Python 3.10 - 3.13 & pause & exit /b 1)
if not exist .venv python -m venv .venv
call .venv\Scripts\activate.bat
python -m pip install --upgrade pip
pip install -r requirements.txt || (echo [PERINGATAN] Sebagian paket gagal. Bila TensorFlow gagal, LSTM otomatis dilewati dan model lain tetap berjalan. & pause)
python -m pytest -q
echo Selesai. Jalankan installation\run-ai.bat untuk menyalakan layanan AI.
pause
