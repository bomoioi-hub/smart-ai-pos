# Dokumentasi API

SMARTMART AI POS memiliki dua kelompok API. **API internal Laravel** (JSON) dipakai oleh layar kasir dan halaman-halaman interaktif; semuanya memerlukan sesi login dan token CSRF, sehingga tidak dimaksudkan untuk diakses aplikasi pihak ketiga. **REST API layanan AI** (FastAPI) hanya dipanggil oleh Laravel dari komputer server, dilindungi token `X-AI-Token`, dan hanya mendengarkan `127.0.0.1`.

## A. API internal Laravel

Setiap permintaan `POST`, `PUT`, dan `DELETE` wajib menyertakan header `X-CSRF-TOKEN` (diambil dari `<meta name="csrf-token">`) dan cookie sesi. Bila hak akses tidak mencukupi, respons berupa `403 {"message": "Anda tidak memiliki hak akses untuk tindakan ini."}`. Pelanggaran aturan bisnis (stok kurang, pembayaran kurang, voucher kedaluwarsa, dan sejenisnya) menghasilkan `422 {"message": "..."}` dengan pesan berbahasa Indonesia yang aman ditampilkan ke pengguna.

### Kasir (hak akses `pos.access`)

| Metode & URL | Fungsi |
|---|---|
| `GET /pos/scan?code={barcode/kode}` | Cari produk persis berdasarkan barcode atau kode. `404` bila tidak ditemukan. |
| `GET /pos/search?q={teks}` | Cari produk (nama, kode, barcode), maksimal 15 hasil. |
| `GET /pos/customers?q={teks}` | Cari pelanggan/member (nama, HP, no. member). |
| `POST /pos/calculate` | Pratinjau perhitungan keranjang di server (harga, grosir, promo, diskon, voucher, poin, pajak). |
| `POST /pos/checkout` | Simpan transaksi (idempoten berdasarkan `client_uuid`). |
| `GET /pos/held`, `POST /pos/hold`, `POST /pos/held/{id}/resume`, `DELETE /pos/held/{id}` | Tahan, lihat, lanjutkan, dan hapus transaksi tertahan. |
| `GET /pos/receipt/{sale}?width=58\|80&autoprint=1` | Struk HTML thermal. |

Contoh `POST /pos/checkout`:

```json
{
  "client_uuid": "0b6c1c64-2d8e-4c3c-9b0a-6f5f8a8b4e21",
  "customer_id": 20,
  "items": [
    {"product_id": 1, "qty": 2, "discount_amount": 0},
    {"product_id": 17, "qty": 3}
  ],
  "transaction_discount": 0,
  "voucher_code": "HEMAT10K",
  "redeem_points": 0,
  "payments": [
    {"method": "qris", "amount": 20000, "reference": "QR-88123"},
    {"method": "cash", "amount": 50000}
  ],
  "authorization": {"username": "manajer", "pin": "******"}
}
```

Respons sukses:

```json
{
  "message": "Transaksi berhasil disimpan.",
  "sale": {"id": 45246, "invoice_no": "INV-20261218-0047", "total": 61400, "paid": 70000, "change": 8600, "points_earned": 6},
  "receipt_url": "http://.../pos/receipt/45246?autoprint=1"
}
```

Harga dari browser **tidak pernah dipercaya**: server selalu menghitung ulang dari data produk, promosi, voucher, dan pengaturan pajak. Kolom `authorization` hanya diperlukan bila diskon manual melebihi batas kasir. Mengirim ulang permintaan dengan `client_uuid` yang sama akan mengembalikan transaksi yang sudah tersimpan tanpa memotong stok lagi.

### Lain-lain

| Metode & URL | Hak akses | Fungsi |
|---|---|---|
| `GET /products/data?q=` | `products.view` | Pencarian produk ringkas untuk formulir. |
| `GET /inventory/product-lookup?q=&location=` | gudang/pembelian | Produk + stok per lokasi + daftar batch FEFO. |
| `GET /dashboard/charts` | `dashboard.view` | Data grafik harian, bulanan, dan pergerakan stok. |
| `GET /notifications` | login | Notifikasi stok kritis, kedaluwarsa, dan persetujuan tertunda. |
| `POST /ai/run/{train\|retrain\|predict\|compare}` | `ai.manage` | Memulai job AI (opsional `product_id`). |
| `GET /ai/job-status` | `ai.view` | Status job AI terakhir (untuk *polling*). |
| `GET /ai/health` | `ai.view` | Status layanan AI. |
| `GET /ai/product/{id}/plot.png` | `ai.view` | Proksi grafik Matplotlib dari layanan AI. |
| `GET /reports/{sales\|finance\|inventory\|ai\|promotions}?type=&from=&to=&category=&product=&export=pdf\|xlsx\|print` | `reports.*` | Laporan beserta ekspornya. |

## B. REST API layanan AI (FastAPI)

Alamat bawaannya `http://127.0.0.1:8001`. Semua endpoint kecuali `/health` wajib menyertakan header `X-AI-Token: <AI_SERVICE_TOKEN>`. Dokumentasi interaktif OpenAPI tersedia di `http://127.0.0.1:8001/docs` (hanya dapat dibuka dari komputer server).

### `GET /health`

```json
{"status": "ok", "version": "1.0.0", "database": true, "tensorflow": true, "xgboost": true, "busy": false,
 "libraries": {"numpy": "2.5.5", "pandas": "3.1.2", "scikit-learn": "1.10.0", "tensorflow": "2.22.0"}}
```

### `POST /jobs`

```json
{"type": "train", "job_uuid": "a6f3…", "product_ids": null, "user_id": 3}
```

Nilai `type` yang diterima adalah `train`, `retrain`, `predict`, atau `compare`. Nilai `job_uuid` merujuk baris `ai_jobs` yang sudah dibuat Laravel; bila kosong, layanan AI membuat barisnya sendiri. Respons `200 {"job_uuid": "...", "status": "queued"}` dikembalikan segera, sementara pekerjaan berjalan di latar belakang. Bila masih ada job yang berjalan, respons yang diterima adalah `409`, karena hanya satu job yang diproses pada satu waktu.

### `GET /jobs/{job_uuid}`

```json
{"job_uuid": "a6f3…", "type": "train", "status": "running", "total_products": 70, "processed_products": 21,
 "message": "Memproses 21/70: Minyak Goreng Bimoli 2L", "started_at": "2026-12-18T09:00:00", "finished_at": null}
```

### `GET /plots/product/{id}.png?days=90`

Mengembalikan gambar PNG berisi penjualan aktual, prediksi periode uji, dan prediksi 30 hari beserta interval.

### Tabel hasil

Layanan AI menulis ke tabel `ai_model_runs` (evaluasi setiap model), `ai_forecasts` (prediksi harian), dan `ai_recommendations` (kebutuhan stok). Struktur lengkapnya ada di [Dokumentasi Database](03-database.md), sedangkan metodologinya ada di [Dokumentasi AI](05-dokumentasi-ai.md).

### Menjalankan tanpa HTTP

Untuk otomasi atau pemecahan masalah, pipeline dapat dijalankan langsung dari folder `ai-service`:

```
.venv\Scripts\python.exe -m app.cli train          # semua produk
.venv\Scripts\python.exe -m app.cli predict 1 14   # produk id 1 dan 14
```
