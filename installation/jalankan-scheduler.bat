@echo off
REM Menjalankan jadwal otomatis (backup terjadwal & prediksi AI malam) selama komputer server menyala.
REM Tips: buat shortcut file ini di folder Startup (Win+R lalu ketik shell:startup) agar otomatis berjalan.
cd /d "%~dp0.."
title SMARTMART Scheduler
C:\xampp\php\php.exe artisan schedule:work
