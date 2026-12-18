@echo off
REM ============================================================
REM  SMARTMART AI POS - Instalasi di Windows + XAMPP
REM  Jalankan dari folder proyek: installation\install-windows.bat
REM ============================================================
setlocal
cd /d "%~dp0.."
set PHP=C:\xampp\php\php.exe
set MYSQL=C:\xampp\mysql\bin\mysql.exe
if not exist "%PHP%" (
  echo [GAGAL] PHP XAMPP tidak ditemukan di %PHP%. Ubah variabel PHP di file ini.
  pause & exit /b 1
)
echo [1/6] Memeriksa versi PHP...
"%PHP%" -r "if (version_compare(PHP_VERSION, '8.2.0', '<')) { echo 'PHP minimal 8.2, terpasang '.PHP_VERSION; exit(1);} echo 'PHP '.PHP_VERSION.' OK';" || (pause & exit /b 1)
echo.
echo [2/6] Memeriksa ekstensi PHP (gd, zip, intl, mbstring, pdo_mysql)...
"%PHP%" -r "$m=['gd','zip','intl','mbstring','pdo_mysql','fileinfo']; $x=array_filter($m, fn($e)=>!extension_loaded($e)); if($x){echo 'Aktifkan di C:\xampp\php\php.ini: extension='.implode(', extension=',$x); exit(1);} echo 'Ekstensi OK';" || (pause & exit /b 1)
echo.
if not exist vendor\autoload.php (
  echo [GAGAL] Folder vendor tidak ada. Gunakan paket rilis ZIP ^(sudah berisi vendor^) atau jalankan: composer install --no-dev
  pause & exit /b 1
)
echo [3/6] Menyiapkan file .env...
if not exist .env (
  copy .env.example .env >nul
  "%PHP%" artisan key:generate --force
  "%PHP%" -r "$f='.env'; $s=file_get_contents($f); $s=preg_replace('/^AI_SERVICE_TOKEN=.*/m','AI_SERVICE_TOKEN='.bin2hex(random_bytes(16)),$s); file_put_contents($f,$s);"
) else ( echo .env sudah ada, dilewati. )
echo [4/6] Membuat database "smartmart" (MySQL XAMPP harus sudah Start)...
"%MYSQL%" -u root -e "CREATE DATABASE IF NOT EXISTS smartmart CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" || (echo [GAGAL] Tidak dapat terhubung ke MySQL. Start MySQL di XAMPP Control Panel. & pause & exit /b 1)
echo [5/6] Membuat tabel...
"%PHP%" artisan migrate --force || (pause & exit /b 1)
echo.
choice /C YT /M "Isi DATA DEMO (produk, transaksi 1 tahun untuk mencoba AI)? Y=Ya  T=Tidak (toko baru)"
if errorlevel 2 (set SEED_DEMO=false) else (set SEED_DEMO=true)
"%PHP%" artisan db:seed --force
echo [6/6] Mengoptimalkan...
"%PHP%" artisan storage:link >nul 2>&1
"%PHP%" artisan optimize:clear >nul
echo.
echo ============================================================
echo  SELESAI. Buka: http://localhost/smartmart-ai-pos/
echo  Login awal : superadmin / password123  (SEGERA ganti kata sandi)
echo  Layanan AI : jalankan installation\setup-ai.bat (sekali), lalu installation\run-ai.bat
echo ============================================================
pause
