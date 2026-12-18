# Deploy ke InfinityFree (swalayan-pos.infinityfree.io)

Panduan ini memasang SMARTMART AI POS di hosting gratis InfinityFree. Aplikasi dirancang untuk berjalan offline di XAMPP, jadi di hosting ia berjalan dalam **mode hosting**. Kasir, persediaan, pembelian, laporan, hak akses, dan backup berfungsi penuh, tetapi ada empat hal yang tidak dapat berjalan karena InfinityFree tidak mengizinkan proses latar belakang, cron, maupun Python. Hal tersebut adalah pelatihan dan prediksi AI (hasilnya dilatih di komputer lokal lalu diimpor, lihat bab 7), backup terjadwal (gunakan tombol **Unduh Backup Langsung** secara rutin), penjadwal (`schedule:run`), dan grafik Matplotlib di halaman prediksi produk. Grafik Chart.js tetap tampil.

Paket hosting sudah disesuaikan dengan batasan InfinityFree dan diuji pada simulasi dengan kondisi serupa: aplikasi di akar domain, `proc_open`/`exec` dimatikan, dan `open_basedir` aktif. Paket ini tidak memuat berkas PHP, JS, atau HTML di atas 1 MB, tidak memuat berkas lain di atas 10 MB, `.htaccess` berukuran di bawah 10 kB, dan jumlah berkasnya sekitar 11.900 (±40% kuota inode). Pada simulasi itu, 25 dari 25 pemeriksaan lolos, meliputi 38 halaman, transaksi kasir tanpa transaksi ganda, ekspor PDF dan Excel, upload logo, backup, serta perlindungan `.env` dan `vendor`.

## Isi paket

```
smartmart-ai-pos-infinityfree/
├── htdocs/        → isi folder ini diunggah ke htdocs di hosting (sudah termasuk vendor/ dan .env)
├── database/      → 01 … 12 *.sql.gz  (data demo lengkap, diimpor berurutan)
│                    instalasi-bersih-tanpa-demo.sql.gz  (alternatif: tanpa produk/transaksi demo)
└── PANDUAN-DEPLOY.md
```

Kredensial akun **tidak** ada di dalam paket. Kredensial dikirim terpisah dalam berkas `AKUN-RAHASIA-swalayan-pos.txt`. Semua akun memakai kata sandi acak 14 karakter, dan akun supervisor memakai PIN acak 6 digit. Kata sandi demo `password123` tidak berlaku di database hosting.

## 1. Siapkan akun dan SSL

Masuk ke panel InfinityFree, pastikan akun hosting untuk domain `swalayan-pos.infinityfree.io` sudah aktif, lalu buka **SSL Certificates** dan aktifkan sertifikat untuk domain tersebut. Paket sudah disetel untuk `https://` (`FORCE_HTTPS=true`). Bila SSL belum aktif, ubah tiga baris di `htdocs/.env` menjadi `APP_URL=http://swalayan-pos.infinityfree.io`, `FORCE_HTTPS=false`, dan `SESSION_SECURE_COOKIE=false`. Tanpa perubahan itu, login akan kembali ke halaman login terus-menerus, karena cookie aman tidak dikirim lewat http.

## 2. Buat database

Di panel akun, buka **MySQL Databases** lalu buat database baru, misalnya `smartmart`. InfinityFree menamainya dengan awalan akun, misalnya `if0_12345678_smartmart`. Catat empat nilai yang tampil di panel: **MySQL Hostname** (contoh `sql123.infinityfree.com`, jangan `localhost`), **MySQL Username**, **MySQL Password**, dan nama database lengkap.

## 3. Impor database lewat phpMyAdmin

Klik **phpMyAdmin** di sebelah database tersebut, pilih database-nya di panel kiri, lalu buka tab **Import**. Unggah berkas dari folder `database/` satu per satu **sesuai urutan nomor**: mulai dari `01-struktur-dan-data-utama.sql.gz`, lalu `02-…` sampai `12-…`. Tunggu sampai muncul pesan hijau sebelum lanjut ke berkas berikutnya. Berkas `.sql.gz` dapat diunggah apa adanya karena phpMyAdmin membukanya sendiri. Setiap berkas berukuran di bawah 1,5 MB terkompresi (maksimal 7,1 MB SQL), sehingga impor selesai jauh di bawah batas waktu 60 detik. Bila sebuah impor terputus atau gagal, cukup impor ulang berkas yang sama. Semua berkas memakai `DROP TABLE IF EXISTS` dan `REPLACE INTO`, sehingga aman diimpor dua kali; hal ini sudah diuji dengan mengimpor setiap berkas dua kali dan hasilnya tetap identik dengan sumber.

Bila swalayan akan langsung memakai data sungguhan, impor hanya `instalasi-bersih-tanpa-demo.sql.gz`. Berkas ini berisi seluruh tabel, peran dan hak akses, satuan, kategori, lokasi, dan ketujuh akun dengan kredensial yang sama, tanpa produk maupun transaksi demo.

Setelah impor data demo, tab **Structure** harus menampilkan 60 tabel. Tabel `sales` berisi 45.292 baris dan tabel `products` berisi 70 baris.

## 4. Isi koneksi database di `.env`

Buka `htdocs/.env` dengan Notepad atau editor teks lain, lalu isi empat baris berikut dengan nilai dari langkah 2:

```
DB_HOST=sql123.infinityfree.com
DB_DATABASE=if0_12345678_smartmart
DB_USERNAME=if0_12345678
DB_PASSWORD=kata-sandi-mysql-dari-panel
```

Baris lain sudah disetel untuk InfinityFree: `APP_ENV=production`, `APP_DEBUG=false`, sesi dan cache berbasis berkas, `QUEUE_CONNECTION=sync`, `AI_SERVICE_URL` kosong (mode hosting), `BACKUP_METHOD=php`, dan `BACKUP_MAX_FILE_MB=9`. Berkas `.env` ini berisi `APP_KEY` unik dan kata sandi database, jadi jangan diunggah ke GitHub dan jangan dibagikan.

## 5. Unggah berkas dengan FileZilla

Buka FileZilla, pilih **File → Site Manager → New Site**, isi **Host** `ftpupload.net`, **Port** `21`, **Logon Type** *Normal*, lalu isi username dan kata sandi FTP dari panel (**FTP Details**). Aktifkan **Server → Force showing hidden files**, karena `.env` dan `.htaccess` adalah berkas tersembunyi yang wajib ikut terunggah. Masuk ke folder `htdocs` di sisi server dan hapus berkas bawaan InfinityFree di dalamnya (misalnya `index2.html`). Setelah itu, seret **isi** folder `htdocs/` dari paket (bukan foldernya) ke dalam `htdocs` di server.

Jangan mengunggah berkas ZIP untuk diekstrak di server, karena InfinityFree menghapus ZIP yang diunggah lewat FTP. Proses unggah sekitar 11.900 berkas biasanya memakan waktu 20–60 menit, tergantung koneksi. Setelah selesai, periksa panel **Failed transfers** di FileZilla. Bila ada berkas yang gagal, klik kanan lalu pilih **Reset and requeue all**.

Hasilnya di server harus seperti ini:

```
htdocs/
├── .env  .htaccess  index.php  artisan  composer.json …
├── app/  bootstrap/  config/  database/  public/  resources/  routes/  storage/  vendor/
```

## 6. Login pertama

Buka https://swalayan-pos.infinityfree.io. Saat pertama kali dibuka, InfinityFree kadang menampilkan halaman pemeriksaan browser selama beberapa detik, dan itu normal. Login sebagai `superadmin` dengan kata sandi dari `AKUN-RAHASIA-swalayan-pos.txt`. Segera buka **Profil & Kata Sandi** untuk mengganti kata sandi dan PIN, lalu bagikan akun lain hanya kepada orang yang membutuhkannya. Periksa juga **Sistem → Identitas & Pengaturan** untuk nama dan logo swalayan.

## 7. Memperbarui hasil AI

Layanan AI hanya berjalan di komputer lokal (XAMPP + Python). Agar prediksi di hosting mencerminkan penjualan terbaru, jalankan siklus berikut, misalnya seminggu sekali. Pertama, di hosting buka **Sistem → Backup & Restore** dan klik **Unduh Backup Langsung**. Kedua, restore berkas itu ke XAMPP lokal (menu yang sama di aplikasi lokal), sehingga ID produk di lokal sama persis dengan di hosting. Ketiga, nyalakan layanan AI lokal (`installation\run-ai.bat`), lalu jalankan **Retrain Model** atau **Generate Prediction** di Dashboard AI lokal. Keempat, di folder aplikasi lokal jalankan:

```
php artisan ai:export-hosting
```

Perintah ini menghasilkan `storage\app\ai-hasil-hosting.sql`, yang berisi tabel `ai_jobs`, `ai_model_runs`, `ai_forecasts`, dan `ai_recommendations`. Kelima, impor berkas tersebut ke database hosting lewat phpMyAdmin. Berkas ini hanya mengganti isi tabel `ai_*`, sehingga transaksi yang terjadi di hosting selama proses berlangsung tidak terhapus. Pada data demo, ukurannya sekitar 0,6 MB.

## 8. Backup di hosting

Backup terjadwal tidak berjalan karena InfinityFree tidak menyediakan cron. Gunakan **Unduh Backup Langsung** secara rutin, misalnya setiap tutup toko. Tombol ini membuat dump database dan langsung mengalirkannya ke browser dalam bentuk `.sql.gz` tanpa menyimpan berkas di server. Dengan data demo satu tahun, ukurannya ±8,4 MB terkompresi dan proses pada simulasi memakan waktu ±15 detik.

Tombol **Buat Backup Sekarang** tetap tersedia, tetapi InfinityFree menghapus berkas di atas 10 MB. Karena itu, backup yang disimpan di server dibatasi 9 MB. Backup yang lebih besar ditandai *gagal* dengan pesan yang mengarahkan ke unduhan langsung, sehingga tidak ada backup yang tampak berhasil padahal berkasnya sudah dihapus hosting. Dengan alasan yang sama, restore yang memerlukan backup pengaman di atas 9 MB akan dibatalkan tanpa mengubah data. Untuk database sebesar itu, lakukan restore lewat tab **Import** di phpMyAdmin.

## 9. Batasan yang perlu dipahami

InfinityFree adalah hosting gratis tanpa jaminan ketersediaan. Batas waktu eksekusinya 60 detik per permintaan, dan ada batas CPU serta jumlah kunjungan harian; akun yang melewatinya dapat ditangguhkan sementara. Laporan per produk untuk periode satu tahun dan ekspor PDF besar adalah operasi terberat. Bila muncul error waktu habis, persempit periode atau filter laporan. Untuk operasional kasir sehari-hari di toko, instalasi lokal XAMPP/LAN sesuai rancangan awal (lihat [Panduan Instalasi](01-instalasi.md) dan [Panduan LAN](02-jaringan-lan.md)) tetap lebih andal, karena tidak bergantung pada internet. Pemasangan di InfinityFree paling cocok untuk demonstrasi, pelatihan pengguna, atau pemantauan jarak jauh.

## 10. Troubleshooting

| Gejala | Penyebab dan penyelesaian |
|---|---|
| Semua halaman 404 atau muncul daftar berkas | `.htaccess` di `htdocs` belum terunggah. Aktifkan *Force showing hidden files* di FileZilla, lalu unggah ulang. |
| HTTP 500 / "This page isn't working" | Isi `DB_*` di `.env` salah, atau `.env` belum terunggah. Bila masih gagal, hapus isi `storage/framework/views/` dan `bootstrap/cache/` (kecuali `.gitignore`), lalu muat ulang. |
| Login kembali ke halaman login terus | SSL belum aktif tetapi `.env` masih memakai https. Lihat bab 1. |
| Tampilan berantakan atau CSS tidak termuat | Tautan aset http di halaman https (mixed content). Pastikan `FORCE_HTTPS=true` dan `APP_URL` diawali `https://`. |
| "Class … not found" setelah unggah | Ada berkas yang gagal terunggah. Unggah ulang folder `vendor/` dan `app/` dengan opsi *Overwrite if size differs*. |
| Logo tidak tersimpan | Folder `public/uploads/branding` belum ada. Buat lewat FileZilla, lalu unggah ulang logo. |
| Dashboard AI kosong | Hasil AI belum diimpor. Lihat bab 7. |
| Backup "gagal: melebihi batas berkas" | Ini perilaku yang disengaja (bab 8). Gunakan **Unduh Backup Langsung**. |
| Error waktu habis (60 detik) | Persempit periode laporan, atau impor ulang berkas SQL yang terputus. |
