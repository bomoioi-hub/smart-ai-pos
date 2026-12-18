# Changelog

Format mengikuti [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/) dan [Semantic Versioning](https://semver.org/lang/id/).

## [1.1.0] — 2026-12-18

### Ditambahkan
- **Mode hosting** untuk shared hosting tanpa Python/cron (mis. InfinityFree): kosongkan `AI_SERVICE_URL`, maka aplikasi tidak memanggil layanan AI, tombol pelatihan disembunyikan, dan prediksi hasil impor tetap tampil.
- `php artisan ai:export-hosting`: ekspor hasil AI (tabel `ai_*`) ke SQL untuk diimpor ke database hosting.
- **Unduh Backup Langsung**: dump `.sql.gz` dialirkan ke browser tanpa disimpan di server.
- Opsi `.env` baru: `FORCE_HTTPS`, `BACKUP_METHOD` (auto/php), `BACKUP_MAX_FILE_MB`.
- **Mode demo publik** (`DEMO_MODE`): akun demo dengan login sekali klik di halaman login; menu Sistem hanya-lihat, ganti kata sandi/PIN, penghapusan, unggahan, dan unduhan backup diblokir; IP pengunjung tidak disimpan.
- Panduan [Deploy ke InfinityFree](documentation/08-deploy-infinityfree.md).

### Diperbaiki
- Deteksi `mysqldump` tidak lagi gagal di hosting dengan `open_basedir` atau `proc_open` dimatikan.
- Logo dan favicon kembali ke gambar bawaan bila berkasnya hilang.
- Backup tersimpan yang melebihi batas ukuran ditandai gagal dengan pesan jelas; restore dibatalkan tanpa mengubah data bila backup pengaman tidak dapat dibuat.

## [1.0.0] — 2026-12-18

Rilis pertama.

### Ditambahkan
- **Fondasi**: Laravel 12 (kompatibel PHP 8.2 / XAMPP 8.2.12), MySQL/MariaDB, autentikasi dengan pembatasan percobaan login, RBAC dinamis (6 peran bawaan, 46 hak akses), identitas swalayan (nama, logo, favicon, alamat, pajak, footer struk) yang tampil di login, sidebar, navbar, struk, PDF, Excel, dan halaman cetak.
- **Master data**: produk (barcode EAN-13 internal, harga grosir, margin, min/maks, MOQ, lokasi rak, foto, FEFO), kategori & subkategori, merek, satuan desimal, supplier, pelanggan/member, import/export Excel, cetak label barcode.
- **Kasir (POS)**: scan barcode, pencarian, diskon item & transaksi dengan otorisasi PIN supervisor, promosi otomatis, voucher, poin member, PPN inklusif/eksklusif, pembayaran tunai/non-tunai/campuran (QRIS dicatat), hold/resume, struk 58/80 mm, cetak ulang, void & retur/refund dengan audit, buka/tutup kasir, kas masuk/keluar, rekonsiliasi kas, idempotensi transaksi.
- **Persediaan**: stok per lokasi, batch & kedaluwarsa (FEFO), kartu stok, stok masuk/keluar, penyesuaian, barang rusak & kedaluwarsa, stock opname, transfer antar lokasi, notifikasi stok kritis.
- **Pembelian**: purchase request, purchase order, persetujuan manajer (pemisahan tugas), penerimaan barang dengan pencocokan PO, invoice & utang supplier, pembayaran, retur supplier.
- **AI**: layanan FastAPI lokal; Moving Average, Exponential Smoothing (Holt-Winters), Random Forest, XGBoost, LSTM; validasi rolling-origin; MAE/RMSE/MAPE/sMAPE; koreksi permintaan tersensor; pemilihan model per produk; prediksi 7/14/30 hari; safety stock, reorder point, rekomendasi pembelian; dashboard AI; grafik Matplotlib; reproduktibilitas (hash data, seed, versi pustaka).
- **Laporan**: penjualan (8 jenis), keuangan (laba rugi, arus kas, pengeluaran), persediaan (9 jenis), AI (5 jenis), efektivitas promosi — filter tanggal/kategori/produk, ekspor PDF/Excel/cetak.
- **Keamanan & operasional**: audit log, backup manual & terjadwal, restore dengan backup pengaman, header keamanan, akses LAN.
- **Pengujian**: 66 tes PHPUnit (494 asersi) termasuk uji konkurensi multi-proses, 20 tes pytest, benchmark kinerja.
- **Dokumentasi**: instalasi, LAN, database, API, AI, panduan pengguna umum & per peran dengan tangkapan layar.
