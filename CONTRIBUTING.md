# Panduan Kontribusi

Terima kasih atas minat Anda mengembangkan SMARTMART AI POS. Proyek ini terbuka untuk perbaikan bug, fitur baru, terjemahan, dan dokumentasi.

## Alur kerja

1. *Fork* repositori, lalu buat cabang dari `main`: `git checkout -b fitur/nama-singkat`.
2. Siapkan lingkungan pengembangan: PHP 8.2+, Composer, MySQL/MariaDB, Python 3.10–3.13. Jalankan `composer install`, salin `.env.example` ke `.env`, lalu `php artisan key:generate` dan `php artisan migrate --seed`. Untuk layanan AI, buat *virtual environment* di `ai-service/.venv` lalu `pip install -r ai-service/requirements.txt`.
3. Buat database uji `smartmart_test` (pengujian memakai MySQL karena penguncian baris dan transaksi harus diuji pada mesin yang sama dengan produksi).
4. Pastikan semua pengujian lulus sebelum mengirim *pull request*:
   - `php artisan test`
   - `cd ai-service && python -m pytest -q`
5. Kirim *pull request* dengan deskripsi perubahan, alasan, dan cara mengujinya.

## Aturan penting

- **Semua perubahan stok wajib melalui `App\Services\InventoryService`.** Jangan menulis langsung ke `products.stock`, `product_stocks`, atau `stock_batches`. Setiap perubahan harus menghasilkan baris kartu stok.
- Operasi yang mengubah lebih dari satu tabel harus berada dalam `DB::transaction`, dan baris yang diperebutkan dikunci dengan `lockForUpdate()` dalam urutan yang konsisten.
- Jangan pernah mempercayai harga atau total dari browser; hitung ulang di server.
- Tindakan sensitif (perubahan harga, stok, hak akses, void, retur, persetujuan) wajib dicatat dengan `AuditLogger`.
- AI tidak boleh membuat pembelian otomatis dan tidak boleh menampilkan prediksi untuk produk tanpa data yang memadai.
- Teks antarmuka memakai Bahasa Indonesia yang baku namun ringkas.
- Gaya kode PHP mengikuti PSR-12 (`./vendor/bin/pint` bila tersedia), Python mengikuti PEP 8.
- **Jangan pernah** meng-*commit* `.env`, kata sandi, API key, data transaksi atau pelanggan asli, maupun berkas backup.

## Melaporkan bug

Buka *issue* dengan langkah reproduksi, perilaku yang diharapkan dan yang terjadi, versi aplikasi, versi PHP/XAMPP/Python, serta potongan `storage/logs/laravel.log` (hapus data sensitif terlebih dahulu). Untuk celah keamanan, mohon laporkan secara privat ke pengelola repositori dan jangan dibuka sebagai *issue* publik.
