# SMARTMART AI POS

**Sistem kasir (POS) dan operasional swalayan dengan prediksi stok berbasis AI, yang berjalan sepenuhnya offline di XAMPP Windows.**

SMARTMART AI POS adalah aplikasi web open source untuk swalayan kecil dan menengah. Aplikasi ini mencakup kasir, persediaan dengan batch dan kedaluwarsa (FEFO), pembelian dengan persetujuan berjenjang, promosi dan loyalitas member, laporan keuangan, serta modul AI yang meramalkan permintaan setiap produk dan merekomendasikan jumlah pembelian. Seluruh proses berjalan di komputer toko: tanpa internet, tanpa layanan cloud, tanpa API berbayar, dan tanpa AI pihak ketiga.

![Dashboard](screenshots/02-dashboard.png)

## Fitur utama

**Kasir.** Scan barcode USB, pencarian nama instan, harga grosir otomatis, promosi otomatis (diskon persen, potongan, harga khusus member, beli X gratis Y), voucher, poin member, PPN inklusif atau eksklusif, pembayaran tunai, debit, kredit, QRIS, transfer, e-wallet, dan campuran, hold/resume, void dan retur dengan otorisasi PIN supervisor, struk thermal 58/80 mm, cetak ulang bertanda, serta buka/tutup kasir dengan rekonsiliasi kas. Setiap keranjang membawa kode unik sehingga transaksi dan pemotongan stok tidak pernah terjadi dua kali, termasuk saat jaringan terputus.

**Persediaan.** Stok per lokasi (gudang dan display), batch dengan FEFO otomatis, HPP rata-rata tertimbang, stok masuk/keluar, penyesuaian, barang rusak dan kedaluwarsa, transfer antarlokasi yang mempertahankan batch, stock opname bertahap, kartu stok lengkap, dan notifikasi stok kritis. Semua perubahan stok melewati satu layanan transaksional dengan penguncian baris database.

**Pembelian.** Alur Purchase Request → persetujuan → Purchase Order → persetujuan → penerimaan bertahap dengan pencocokan PO → invoice dan utang supplier → pembayaran → retur supplier, dengan pemisahan tugas (pembuat PO tidak dapat menyetujui PO-nya sendiri).

**Kecerdasan buatan.** Lima model (Moving Average, Exponential Smoothing/Holt-Winters, Random Forest, XGBoost, LSTM) dibandingkan per produk dengan validasi *rolling-origin* time series tanpa kebocoran data. Model terbaik dipilih berdasarkan MAE, dan LSTM hanya dipakai bila datanya mencukupi. Sistem menghitung prediksi 7/14/30 hari dan bulanan, safety stock, reorder point, serta rekomendasi jumlah pesan berbasis *periodic review order-up-to* yang memperhitungkan lead time, barang dalam perjalanan, MOQ, dan stok maksimum. Rekomendasi diubah menjadi Purchase Request draft yang tetap memerlukan persetujuan manusia; AI tidak pernah membeli otomatis, dan produk tanpa riwayat tidak diberi angka rekaan.

**Laporan dan administrasi.** Laporan penjualan (8 jenis), keuangan (laba rugi, arus kas, pengeluaran), persediaan (9 jenis), AI (5 jenis), dan efektivitas promosi, semuanya dengan filter dan ekspor PDF, Excel, dan cetak. Tersedia juga identitas swalayan yang dapat diubah (nama, logo, favicon, alamat, NPWP, footer struk), hak akses dinamis berbasis peran (6 peran bawaan, 46 hak akses), audit log, serta backup dan restore manual maupun terjadwal.

| | |
|---|---|
| ![Kasir](screenshots/11-kasir-keranjang.png) | ![Pembayaran](screenshots/12-kasir-pembayaran.png) |
| ![Dashboard AI](screenshots/32-dashboard-ai.png) | ![Prediksi produk](screenshots/34-prediksi-produk.png) |
| ![Rekomendasi pembelian](screenshots/33-rekomendasi-ai.png) | ![Laporan laba rugi](screenshots/37-laporan-keuangan.png) |

## Teknologi

| Lapisan | Teknologi |
|---|---|
| Aplikasi web | Laravel 12, PHP 8.2+ (dikunci ke PHP 8.2.12 bawaan XAMPP terbaru), Eloquent |
| Database | MariaDB 10.4+ / MySQL 8 (InnoDB, utf8mb4) |
| Antarmuka | Bootstrap 5, Bootstrap Icons, Chart.js, SweetAlert2, DataTables, jQuery — semuanya disertakan lokal, tanpa CDN |
| Dokumen | Dompdf (PDF), PhpSpreadsheet (Excel), picqer (barcode EAN-13/Code128) |
| Layanan AI | Python 3.10–3.13, FastAPI, TensorFlow/Keras (LSTM), scikit-learn, XGBoost, statsmodels, pandas, NumPy, Matplotlib |

XAMPP versi terbaru untuk Windows masih membawa PHP 8.2.12. Karena itu proyek ini memakai Laravel 12 (dukungan keamanan hingga Februari 2027) agar dapat langsung berjalan di XAMPP tanpa mengganti PHP.

## Arsitektur

```
Browser kasir/admin (LAN)
        │ HTTP
        ▼
Apache (XAMPP) ── Laravel 12 ── MariaDB (smartmart)
                     │  REST + token (127.0.0.1:8001)        ▲
                     ▼                                       │ baca riwayat penjualan,
              Layanan AI (FastAPI) ──────────────────────────┘ tulis prediksi & metrik
              MA · ES · RF · XGBoost · LSTM
```

Layanan AI hanya mendengarkan `127.0.0.1` dan memerlukan token, sehingga tidak dapat diakses dari komputer lain di jaringan. Bila layanan AI mati, kasir, stok, pembelian, dan laporan tetap berjalan normal.

## Instalasi cepat (Windows + XAMPP)

1. Pasang [XAMPP](https://www.apachefriends.org/) (PHP 8.2) dan nyalakan Apache serta MySQL.
2. Ekstrak paket rilis ke `C:\xampp\htdocs\smartmart-ai-pos`. Paket rilis sudah memuat folder `vendor`, sehingga Composer tidak diperlukan.
3. Jalankan `installation\install-windows.bat`: skrip ini membuat `.env`, database, tabel, dan data demo.
4. Buka http://localhost/smartmart-ai-pos lalu login sebagai `superadmin` / `password123`. **Segera ganti kata sandi dan PIN seluruh akun awal.**
5. (Opsional, untuk AI) Pasang Python 3.10–3.13, jalankan `installation\setup-ai.bat` satu kali, lalu `installation\run-ai.bat` setiap kali toko buka.
6. (Opsional) Jalankan `installation\jalankan-scheduler.bat` untuk backup otomatis dan prediksi harian.

Dari kode sumber (git clone), jalankan dahulu `composer install --no-dev --optimize-autoloader`. Panduan lengkap: [documentation/01-instalasi.md](documentation/01-instalasi.md).

### Akun demo

Data demo dibuat oleh seeder dan hanya untuk percobaan. Semua akun memakai kata sandi `password123`; akun `superadmin`, `admin`, dan `manajer` memiliki PIN otorisasi `123456`.

| Username | Peran |
|---|---|
| `superadmin` | Super Admin |
| `admin` | Admin Swalayan |
| `manajer` | Manajer |
| `kasir1`, `kasir2` | Kasir |
| `gudang` | Petugas Gudang |
| `pembelian` | Petugas Pembelian |

## Dokumentasi

| Dokumen | Isi |
|---|---|
| [01 Instalasi](documentation/01-instalasi.md) | XAMPP, ekstensi PHP, database, Python, autostart, pembaruan |
| [02 Jaringan LAN](documentation/02-jaringan-lan.md) | Satu server untuk banyak komputer kasir |
| [03 Database](documentation/03-database.md) | 53 tabel aplikasi, kolom, relasi, ERD |
| [04 API](documentation/04-dokumentasi-api.md) | Endpoint internal Laravel dan layanan AI |
| [05 AI](documentation/05-dokumentasi-ai.md) | Metodologi, pipeline, validasi, rumus pemesanan, referensi |
| [06 Buku Panduan Pengguna](documentation/06-panduan-pengguna.md) | 22 topik dengan tangkapan layar |
| [Panduan per peran](documentation/panduan-peran/) | Super Admin, Admin, Manajer, Kasir, Gudang, Pembelian |
| [07 Laporan Pengujian](documentation/07-laporan-pengujian.md) | Hasil tes, pemetaan ke kebutuhan, kinerja |
| [08 Deploy ke InfinityFree](documentation/08-deploy-infinityfree.md) | Demo publik & mode hosting: database, FTP, `.env`, hasil AI, backup unduh langsung |

## Pengujian

```
php artisan test                                   # 77 tes PHPUnit pada MySQL/MariaDB
cd ai-service && .venv\Scripts\python.exe -m pytest  # 20 tes layanan AI
php artisan smartmart:benchmark                    # uji kinerja (data tidak berubah)
```

Rangkaian tes mencakup autentikasi, otorisasi, transaksi kasir, pemotongan stok, pembelian, retur, persediaan, prediksi dan pelatihan LSTM, laporan, backup/restore, dan uji konkurensi dengan banyak proses PHP yang benar-benar paralel. Pada data demo satu tahun (45.245 transaksi), checkout 5 item rata-rata membutuhkan 36 ms (p95 45 ms). Rincian ada di [laporan pengujian](documentation/07-laporan-pengujian.md).

## Struktur folder

```
app/            Model, controller, layanan (InventoryService, SaleService, …), perintah artisan
database/       Migrasi, seeder (data dasar & demo)
resources/      Tampilan Blade
public/         Front controller, aset lokal (CSS/JS/vendor), logo default
routes/         Rute web & jadwal (backup, prediksi harian)
tests/          PHPUnit (Feature, Concurrency)
ai-service/     Layanan AI Python (FastAPI) + pytest
documentation/  Dokumentasi teknis & buku panduan
installation/   Skrip instalasi Windows, konfigurasi Apache LAN
screenshots/    Tangkapan layar aplikasi
sample-data/    Contoh berkas import produk (dummy)
```

## Keamanan data

Repositori ini tidak memuat kata sandi database, API key, berkas `.env`, data transaksi asli, data pelanggan asli, atau kredensial administrator produksi. Seluruh nama, transaksi, dan pelanggan pada data demo dan tangkapan layar adalah rekaan. Berkas `.env`, backup, unggahan, dan model AI terlatih dikecualikan lewat `.gitignore`. Untuk melaporkan celah keamanan, lihat [CONTRIBUTING.md](CONTRIBUTING.md).

## Kontribusi dan lisensi

Kontribusi dipersilakan; baca [CONTRIBUTING.md](CONTRIBUTING.md) dan [CHANGELOG.md](CHANGELOG.md). Proyek ini dirilis di bawah [Lisensi MIT](LICENSE).
