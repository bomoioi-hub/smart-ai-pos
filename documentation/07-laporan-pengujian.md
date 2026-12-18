# Laporan Pengujian & Quality Assurance

Seluruh pengujian otomatis dapat dijalankan ulang oleh siapa pun. Pengujian Laravel memakai **PHPUnit** pada database MySQL/MariaDB terpisah (`smartmart_test`). MySQL dipilih karena penguncian baris, transaksi, dan konkurensi harus diuji pada mesin database yang sama dengan produksi; SQLite tidak dapat mewakili perilaku tersebut. Pengujian layanan AI memakai **pytest**.

```
# Laravel (buat database smartmart_test terlebih dahulu)
php artisan test

# Layanan AI
cd ai-service && .venv\Scripts\python.exe -m pytest -q

# Uji kinerja (tidak mengubah data; semua transaksi uji di-rollback)
php artisan smartmart:benchmark --checkouts=200
```

## 1. Hasil

| Rangkaian | Hasil |
|---|---|
| PHPUnit — 12 kelas uji | **72 tes lulus, 0 gagal** (527 asersi, ±37 detik; versi 1.1.0) |
| pytest — layanan AI | **20 tes lulus, 0 gagal** (±17 detik) |
| Smoke test 105 halaman sebagai Super Admin | 105 halaman HTTP 200 |
| Uji alur kasir di browser sungguhan (Chrome headless) | scan → member → bayar → struk berhasil, tanpa error JavaScript |
| Uji deploy Apache subfolder (`/smartmart-ai-pos/`) | aplikasi berjalan; `.env`, `vendor/`, `storage/`, `composer.json`, kode `ai-service/` tidak dapat diakses (403/404) |

## 2. Pemetaan terhadap daftar pengujian spesifikasi

| Pengujian yang diminta | Bukti (berkas → tes) |
|---|---|
| Authentication testing | `AuthenticationTest` — login sukses/gagal, hashing kata sandi, pembatasan percobaan login, akun nonaktif ditolak & dikeluarkan, logout, audit, header keamanan |
| Authorization testing | `AuthorizationTest` — batasan tiap peran, Super Admin penuh, perubahan hak akses dinamis berlaku seketika, admin tidak dapat menyentuh Super Admin, respons 403 JSON, `ai.config` |
| Product CRUD testing | `ProductTest` — kode otomatis, stok awal, barcode unik, konfirmasi harga di bawah modal, audit perubahan harga, hapus aman (soft delete) |
| Barcode testing | `ProductTest::test_ean13_generation_scan_and_svg` — check digit EAN-13, scan kasir, SVG, cetak label |
| POS transaction testing | `PosTransactionTest` (17 tes) — total, PPN inklusif/eksklusif, grosir, promo persen & beli-X-gratis-Y, voucher & kuota, poin, pembayaran campuran, validasi pembayaran, hold/resume, otorisasi diskon |
| Stock deduction testing | `PosTransactionTest` — pemotongan sekali, FEFO, stok kurang ditolak, stok negatif hanya dengan izin; `InventoryTest` — invarian buku besar |
| Purchase testing | `PurchaseTest` — PR→setuju→PO→setuju→terima sebagian→terima penuh, HPP rata-rata, invoice, utang, pembayaran sebagian/lunas, penolakan terima melebihi PO, pemisahan tugas |
| Supplier testing | `PurchaseTest::test_supplier_crud_and_archive_guard` |
| Return testing | `PosTransactionTest::test_partial_return...` (refund proporsional, restock, barang rusak, batas retur); `PurchaseTest::test_supplier_return...` |
| Inventory testing | `InventoryTest` — HPP rata-rata tertimbang, stok masuk/keluar/rusak/kedaluwarsa per batch, transfer mempertahankan batch & kedaluwarsa, opname termasuk penjualan selama hitung, kartu stok & ekspor |
| AI prediction testing | pytest `test_models.py`, `test_recommend.py`, `test_api.py`; PHPUnit `AiIntegrationTest` (layanan mati = pesan jujur tanpa prediksi palsu, token, job tunggal, rekomendasi → PR draft) |
| LSTM training testing | pytest `test_lstm_is_reproducible_and_scaler_uses_train_only`, `test_lstm_save_and_load`, `test_lstm_refuses_too_little_data` |
| Report testing | `ReportTest` — 25 jenis laporan × (layar, Excel, cetak) + PDF, konsistensi angka keuangan, filter & hak akses |
| Backup testing | `BackupRestoreTest` — backup mysqldump & backup PHP murni |
| Restore testing | `BackupRestoreTest` — restore mengembalikan data, karakter khusus utuh, konfirmasi & hak akses |
| Concurrent transaction testing | `ConcurrencyTest` — 8 **proses PHP terpisah** serentak berebut 5 stok; 4 proses dengan `client_uuid` yang sama |

## 3. Jaminan yang diminta spesifikasi

| Jaminan | Cara pembuktian |
|---|---|
| Tidak ada stok negatif tanpa izin khusus | `test_insufficient_stock_blocks_sale_and_keeps_stock`, `test_negative_stock_only_with_special_permission_flag`, `test_cannot_issue_more_than_available`, `ConcurrencyTest` (stok akhir tepat 0, tidak pernah −) |
| Tidak ada transaksi ganda | `test_same_client_uuid_never_creates_double_transaction...`, `test_parallel_retries_with_same_uuid_create_exactly_one_sale` (4 proses serentak → 1 transaksi) |
| Tidak ada pengurangan stok ganda | tes yang sama + hitungan baris kartu stok; void kedua ditolak tanpa mengembalikan stok lagi |
| Perhitungan total pembayaran akurat | tes total/pajak/promo/voucher/poin/kembalian dengan angka eksak; `test_finance_numbers_are_consistent` |
| Pembatalan mengembalikan stok dengan benar | `test_void_restores_stock_to_original_batch...` (kembali ke batch asal, poin ditarik) |
| Hasil AI dapat direproduksi | `test_lstm_is_reproducible...`, `test_training_never_sees_test_period`; setiap model menyimpan hash data, seed, parameter, versi pustaka |
| Hak akses sesuai peran | `AuthorizationTest` (9 tes) + middleware `perm:` pada setiap route |

Selain itu, invarian akuntansi stok diperiksa langsung pada data demo satu tahun (45.245 transaksi, 148.393 pergerakan stok): stok produk = jumlah kartu stok = jumlah stok per lokasi = jumlah sisa batch, tanpa selisih, tanpa stok negatif, dan total header penjualan selalu sama dengan jumlah barisnya.

## 4. Temuan yang diperbaiki selama pengujian

Pengujian bukan formalitas: beberapa cacat nyata ditemukan oleh tes dan diperbaiki sebelum rilis.

**Deadlock penomoran dokumen saat dua kasir bertransaksi bersamaan.** `ConcurrencyTest` menemukan bahwa pola `INSERT IGNORE` + `SELECT … FOR UPDATE` pada tabel nomor dokumen menimbulkan *deadlock* MySQL (kunci baca bersama yang kemudian dinaikkan menjadi kunci tulis). Pola ini diganti dengan pernyataan atomik `INSERT … ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(last_number + 1)`. Setelah perbaikan, tes lulus berulang kali dan tetap stabil.

**Upaya PIN supervisor yang salah tidak tercatat.** Verifikasi PIN semula berjalan di dalam transaksi checkout, sehingga baris audit `authorization_failed` ikut dibatalkan (*rollback*). Verifikasi dipindahkan ke luar transaksi.

**Stock opname salah menghitung penjualan selama hitung** ketika penjualan terjadi pada detik yang sama dengan pembuatan lembar opname. Acuan waktu diganti dengan nomor urut kartu stok (`snapshot_movement_id`), sehingga hasilnya tepat.

**Konfigurasi `.env` hilang setelah `config:cache`.** Pemanggilan `env()` di luar berkas konfigurasi dipindahkan ke `config/smartmart.php`.

**Akses subfolder XAMPP menghasilkan 404.** `.htaccess` yang lazim dipakai salah membaca *base URL*, sehingga diganti dengan *front controller* di root dan pemetaan aset eksplisit, lalu diverifikasi pada Apache sungguhan.

**Asumsi tes AI yang keliru.** Pada data sintetis yang sangat berisik, Moving Average ternyata mengungguli Random Forest dan Holt-Winters pada satu jendela uji. Tes diganti dengan pemeriksaan yang memang bermakna (pola musiman yang jelas), dan temuan ini justru menegaskan alasan sistem memilih model per produk berdasarkan validasi, bukan memaksakan model kompleks.

## 5. Uji kinerja

Diukur dengan `php artisan smartmart:benchmark` pada data demo satu tahun (45.245 transaksi, 146.741 baris item, 148.393 pergerakan stok), di workspace 2 inti CPU tanpa GPU, sementara pelatihan AI berjalan di latar belakang:

| Skenario | Hasil |
|---|---|
| Checkout kasir 5 item × 200 | rata-rata 36,2 ms · median 36,0 ms · p95 45,0 ms · maks 56,3 ms |
| Ringkasan keuangan 1 tahun | 95 ms |
| Laporan penjualan harian 1 tahun (365 baris) | 95 ms |
| Laporan penjualan per produk 1 tahun | 842 ms |
| Laporan laba rugi bulanan 1 tahun | 205 ms |
| Laporan slow moving 1 tahun | 323 ms |
| Efektivitas promosi 1 tahun | 332 ms |
| Pelatihan AI penuh, 70 produk × 5 model (CLI) | ±14 menit (834 detik) |

Dengan latensi checkout sekitar 36 ms, satu server dapat melayani belasan kasir paralel dengan nyaman. Pelatihan AI berjalan di latar belakang dan tidak mengganggu kasir.

## 6. Keterbatasan pengujian

Uji tampilan dilakukan pada Chrome desktop (1440×900) dan tampilan ponsel. Uji pada printer thermal fisik dan scanner barcode fisik perlu dilakukan di lokasi, karena keduanya bergantung pada perangkat keras. Uji Windows/XAMPP sesungguhnya disimulasikan dengan Apache 2.4 + PHP 8.3 di Linux dan dengan penguncian dependensi ke PHP 8.2.12; jalankan `php artisan test` setelah instalasi untuk memverifikasi lingkungan Anda.
