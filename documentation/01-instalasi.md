# Panduan Instalasi (Windows + XAMPP)

Panduan ini membawa Anda dari komputer kosong sampai SMARTMART AI POS berjalan, termasuk layanan AI. Seluruh langkah dilakukan sekali saja. Setelah terpasang, operasional kasir, stok, laporan, dan AI berjalan tanpa internet. Internet hanya dibutuhkan saat mengunduh XAMPP, Python, dan paket-paket Python ketika instalasi.

## 1. Kebutuhan

Komputer server memerlukan Windows 10 atau 11 64-bit, RAM minimal 4 GB (8 GB disarankan bila memakai LSTM), dan ruang kosong sekitar 3 GB. Perangkat lunak yang dibutuhkan adalah **XAMPP 8.2.x** (PHP 8.2, Apache, MariaDB) dan **Python 3.10–3.13** untuk layanan AI.

Spesifikasi awal menyebut PHP 8.3, tetapi rilis XAMPP terbaru (8.2.12) membawa PHP 8.2 dan MariaDB 10.4. Karena itu aplikasi dibangun di atas **Laravel 12**, yang kompatibel dengan PHP 8.2, dan semua dependensi dikunci ke platform PHP 8.2.12. Aplikasi tetap berjalan di PHP 8.3 atau 8.4 bila Anda memakai paket lain seperti Laragon.

## 2. Pasang XAMPP

Unduh XAMPP untuk Windows dari https://www.apachefriends.org lalu pasang di `C:\xampp`. Buka **XAMPP Control Panel**, lalu klik **Start** pada **Apache** dan **MySQL**.

Aktifkan ekstensi PHP yang dibutuhkan. Buka `C:\xampp\php\php.ini` dengan Notepad, cari baris-baris berikut, hapus tanda titik koma (`;`) di depannya, lalu simpan dan restart Apache:

```
extension=gd
extension=zip
extension=intl
extension=mbstring
extension=fileinfo
extension=pdo_mysql
```

## 3. Salin aplikasi

Ekstrak paket rilis `smartmart-ai-pos-vX.Y.Z.zip` ke `C:\xampp\htdocs\smartmart-ai-pos`. Paket rilis sudah berisi folder `vendor` sehingga Anda **tidak perlu Composer**. Bila mengambil kode langsung dari GitHub (`git clone`), jalankan `composer install --no-dev` di folder tersebut terlebih dahulu.

## 4. Jalankan skrip instalasi

Klik dua kali `installation\install-windows.bat`. Skrip ini memeriksa versi PHP dan ekstensinya, membuat `.env` dari `.env.example` beserta kunci aplikasi dan token AI acak, membuat database `smartmart`, membuat seluruh tabel, lalu menanyakan apakah Anda ingin mengisi **data demo**. Pilih **Y** untuk mencoba aplikasi dengan 70 produk dan riwayat transaksi satu tahun (berguna untuk melihat AI bekerja). Pilih **T** untuk toko baru yang mulai dari nol: Anda akan mendapat peran, akun awal, kategori standar, satuan, lokasi, dan kalender hari libur.

Bila ingin melakukannya secara manual lewat Command Prompt:

```
cd C:\xampp\htdocs\smartmart-ai-pos
copy .env.example .env
C:\xampp\php\php.exe artisan key:generate
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE smartmart CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
C:\xampp\php\php.exe artisan migrate --seed
```

Untuk toko baru tanpa data demo, jalankan `set SEED_DEMO=false` sebelum perintah `migrate --seed`.

## 5. Buka aplikasi

Buka http://localhost/smartmart-ai-pos/ dan masuk dengan akun berikut. **Semua kata sandi awal adalah `password123` dan wajib diganti setelah login pertama** lewat menu profil (klik nama di pojok kanan atas).

| Peran | Username | PIN otorisasi awal |
|---|---|---|
| Super Admin | `superadmin` | 123456 |
| Admin Swalayan | `admin` | 123456 |
| Manajer | `manajer` | 123456 |
| Kasir | `kasir1`, `kasir2` | – |
| Petugas Gudang | `gudang` | – |
| Petugas Pembelian | `pembelian` | – |

Bila MySQL XAMPP Anda memakai kata sandi untuk `root` (sangat disarankan pada komputer toko), isi `DB_PASSWORD` di file `.env`.

## 6. Pasang layanan AI (Python)

Unduh Python 3.12 dari https://www.python.org/downloads/windows/ dan **centang "Add python.exe to PATH"** saat instalasi. Lalu klik dua kali `installation\setup-ai.bat`. Skrip ini membuat *virtual environment* di `ai-service\.venv`, memasang paket dari `requirements.txt` (pandas, scikit-learn, statsmodels, TensorFlow, XGBoost, FastAPI, dan lainnya), lalu menjalankan pengujian pytest. Proses ini memerlukan internet dan bisa memakan waktu 5–15 menit karena TensorFlow berukuran cukup besar.

Setelah itu jalankan `installation\run-ai.bat` dan biarkan jendelanya terbuka. Layanan AI menyala di `http://127.0.0.1:8001` dan hanya menerima koneksi dari komputer itu sendiri. Laravel memanggilnya memakai token `AI_SERVICE_TOKEN` yang otomatis dibuat di `.env`, dan layanan AI membaca konfigurasi database dari file `.env` yang sama.

Bila TensorFlow gagal dipasang (misalnya karena versi Python tidak didukung), layanan AI tetap berjalan: LSTM dilewati secara otomatis, sementara Moving Average, Exponential Smoothing, Random Forest, dan XGBoost tetap dipakai. Status ketersediaan TensorFlow tampil di Dashboard AI.

## 7. Latih model AI pertama kali

Masuk sebagai Manajer atau Super Admin, buka **Kecerdasan Buatan → Dashboard AI**, lalu klik **Train Model**. Pelatihan berjalan di latar belakang dan kemajuannya tampil di layar. Pada data demo, pelatihan 70 produk memakan sekitar 10–15 menit tergantung kecepatan prosesor.

## 8. Jadwal otomatis (backup & prediksi malam)

Jalankan `installation\jalankan-scheduler.bat` dan biarkan jendelanya terbuka. Agar berjalan otomatis setiap komputer menyala, buat *shortcut* file tersebut di folder Startup (tekan `Win+R`, ketik `shell:startup`, lalu tempel shortcut di sana). Penjadwal ini membuat backup database sesuai jadwal di **Identitas & Pengaturan → Backup Otomatis** dan memperbarui prediksi AI setiap pukul 23.30. Untuk menyimpan backup ke hard disk eksternal, isi `BACKUP_PATH=E:/backup-smartmart` di `.env`.

## 9. Pengamanan untuk pemakaian nyata

Sebelum dipakai di toko, ganti seluruh kata sandi dan PIN awal, pastikan `APP_ENV=production` dan `APP_DEBUG=false` di `.env` (sudah menjadi nilai bawaan), beri kata sandi pada akun `root` MySQL, jangan membuka port 3306 (MySQL) maupun 8001 (AI) di firewall, dan lakukan backup rutin ke media terpisah. Setelah mengubah `.env`, jalankan `C:\xampp\php\php.exe artisan optimize` untuk mempercepat aplikasi.

## 10. Pemecahan masalah singkat

| Gejala | Penyebab & solusi |
|---|---|
| Halaman putih / error 500 | Lihat `storage\logs\laravel.log`. Pastikan ekstensi PHP aktif dan folder `storage` serta `bootstrap\cache` dapat ditulisi. |
| "SQLSTATE[HY000] [2002]" | MySQL belum Start di XAMPP Control Panel, atau `DB_*` di `.env` salah. |
| Dashboard AI: "Layanan AI tidak aktif" | Jalankan `installation\run-ai.bat`. Pastikan token di `.env` tidak diubah saat layanan AI sedang berjalan (restart keduanya bila diubah). |
| Apache tidak mau start | Port 80 dipakai aplikasi lain (Skype/IIS). Ubah `Listen 80` di `httpd.conf` atau matikan aplikasi tersebut. |
| Struk tidak tercetak otomatis | Atur printer thermal sebagai *default printer* dan ukuran kertas 58/80 mm, lalu pilih lebar yang sama di **Pengaturan → Struk**. |
| Barcode scanner tidak terbaca | Scanner USB harus bermode *keyboard (HID)* dan mengirim Enter setelah kode (pengaturan pabrik umumnya sudah demikian). |
