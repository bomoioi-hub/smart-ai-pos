# Dokumentasi Database

Database memakai MySQL/MariaDB (InnoDB, utf8mb4). Skema dibuat oleh migrasi Laravel di `database/migrations`. Seluruh kuantitas memakai `DECIMAL(14,3)` agar barang timbang didukung; nilai uang memakai `DECIMAL(16,2)`; HPP memakai `DECIMAL(16,4)`. Dokumen ini dibangkitkan otomatis dari skema aktual.

## Relasi utama

```mermaid
erDiagram
  roles ||--o{ users : memiliki
  roles }o--o{ permissions : permission_role
  categories ||--o{ products : mengelompokkan
  suppliers ||--o{ products : supplier_utama
  products ||--o{ product_stocks : per_lokasi
  locations ||--o{ product_stocks : menyimpan
  products ||--o{ stock_batches : batch_FEFO
  products ||--o{ stock_movements : kartu_stok
  cash_shifts ||--o{ sales : mencatat
  users ||--o{ sales : kasir
  customers ||--o{ sales : membeli
  sales ||--o{ sale_items : berisi
  sales ||--o{ sale_payments : dibayar
  sales ||--o{ sale_returns : diretur
  purchase_requests ||--o{ purchase_orders : dikonversi
  suppliers ||--o{ purchase_orders : dipesan
  purchase_orders ||--o{ purchase_order_items : berisi
  purchase_orders ||--o{ goods_receipts : diterima
  goods_receipts ||--|| purchase_invoices : menagih
  purchase_invoices ||--o{ supplier_payments : dibayar
  products ||--o{ ai_model_runs : dievaluasi
  products ||--o{ ai_forecasts : diprediksi
  products ||--o{ ai_recommendations : direkomendasikan
  ai_jobs ||--o{ ai_model_runs : menghasilkan
```

## Aturan integritas penting

Tabel `products.stock`, `product_stocks.qty`, dan `stock_batches.qty_remaining` hanya diubah oleh `App\Services\InventoryService` di dalam transaksi database dengan penguncian baris produk; setiap perubahan wajib menghasilkan baris `stock_movements`. Invarian berikut diuji otomatis: stok produk = jumlah kartu stok = jumlah stok per lokasi = jumlah sisa batch. Kolom `sales.client_uuid` bersifat unik untuk mencegah transaksi ganda. Data master yang sudah dipakai transaksi (produk, supplier, pengguna, pelanggan) dihapus secara *soft delete* sehingga laporan historis tetap utuh.

## Sistem & Keamanan

### `settings`

Identitas swalayan & konfigurasi (nama, logo, pajak, struk, parameter AI, jadwal backup).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `key` | varchar(100) |  | unik |  |
| `value` | text | ya |  |  |
| `group` | varchar(50) |  |  | default `'general'` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `roles`

Peran pengguna (6 bawaan + peran kustom).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `name` | varchar(100) |  |  |  |
| `slug` | varchar(100) |  | unik |  |
| `description` | varchar(255) | ya |  |  |
| `is_system` | tinyint(1) |  |  | default `0` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `permissions`

Daftar hak akses granular (key seperti `pos.void`).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `key` | varchar(100) |  | unik |  |
| `name` | varchar(150) |  |  |  |
| `group` | varchar(60) |  |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `permission_role`

Pemetaan dinamis peran ↔ hak akses.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `role_id` | bigint(20) unsigned |  | PK | → `roles` |
| `permission_id` | bigint(20) unsigned |  | PK | → `permissions` |

### `users`

Akun pengguna; kata sandi & PIN otorisasi di-hash bcrypt; soft delete.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `role_id` | bigint(20) unsigned |  | indeks | → `roles` |
| `name` | varchar(120) |  |  |  |
| `username` | varchar(50) |  | unik |  |
| `email` | varchar(150) | ya | unik |  |
| `phone` | varchar(30) | ya |  |  |
| `password` | varchar(255) |  |  |  |
| `pin` | varchar(255) | ya |  |  |
| `is_active` | tinyint(1) |  |  | default `1` |
| `last_login_at` | timestamp | ya |  |  |
| `last_login_ip` | varchar(45) | ya |  |  |
| `remember_token` | varchar(100) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `deleted_at` | timestamp | ya |  |  |

### `audit_logs`

Jejak aktivitas penting (login, perubahan harga/stok/hak akses, void, retur, persetujuan).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `user_id` | bigint(20) unsigned | ya | indeks | → `users` |
| `action` | varchar(60) |  | indeks |  |
| `module` | varchar(60) |  | indeks |  |
| `description` | varchar(500) |  |  |  |
| `subject_type` | varchar(120) | ya | indeks |  |
| `subject_id` | bigint(20) unsigned | ya |  |  |
| `old_values` | longtext | ya |  |  |
| `new_values` | longtext | ya |  |  |
| `ip_address` | varchar(45) | ya |  |  |
| `user_agent` | varchar(255) | ya |  |  |
| `created_at` | timestamp |  | indeks | default `current_timestamp()` |

### `backups`

Riwayat file backup.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `filename` | varchar(255) |  |  |  |
| `path` | varchar(500) |  |  |  |
| `size` | bigint(20) unsigned |  |  | default `0` |
| `type` | enum('manual','scheduled','pre-restore') |  |  | default `'manual'` |
| `status` | enum('success','failed') |  |  | default `'success'` |
| `message` | text | ya |  |  |
| `user_id` | bigint(20) unsigned | ya | indeks | → `users` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `document_sequences`

Penghitung nomor dokumen per prefix per hari (atomik).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `prefix` | varchar(10) |  | PK |  |
| `period` | varchar(8) |  | PK |  |
| `last_number` | int(10) unsigned |  |  | default `0` |

### `locations`

Lokasi stok (toko/display & gudang); satu lokasi ditandai lokasi kasir.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `code` | varchar(20) |  | unik |  |
| `name` | varchar(100) |  |  |  |
| `type` | enum('store','warehouse') |  |  | default `'store'` |
| `is_sales_location` | tinyint(1) |  |  | default `0` |
| `is_active` | tinyint(1) |  |  | default `1` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `holidays`

Kalender hari libur — fitur model AI.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `date` | date |  | unik |  |
| `name` | varchar(150) |  |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

## Master Data

### `categories`

Kategori & subkategori (parent_id).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `parent_id` | bigint(20) unsigned | ya | indeks | → `categories` |
| `code` | varchar(20) |  | unik |  |
| `name` | varchar(100) |  |  |  |
| `description` | varchar(255) | ya |  |  |
| `is_active` | tinyint(1) |  |  | default `1` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `brands`

Merek.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `name` | varchar(100) |  | unik |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `units`

Satuan; allow_decimal untuk barang timbang.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `name` | varchar(50) |  | unik |  |
| `symbol` | varchar(15) |  |  |  |
| `allow_decimal` | tinyint(1) |  |  | default `0` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `suppliers`

Supplier, lead time, termin, saldo utang.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `code` | varchar(20) |  | unik |  |
| `name` | varchar(150) |  |  |  |
| `contact_person` | varchar(120) | ya |  |  |
| `phone` | varchar(30) | ya |  |  |
| `email` | varchar(150) | ya |  |  |
| `address` | text | ya |  |  |
| `lead_time_days` | smallint(5) unsigned |  |  | default `3` |
| `payment_term_days` | smallint(5) unsigned |  |  | default `30` |
| `balance` | decimal(16,2) |  |  | default `0.00` |
| `notes` | text | ya |  |  |
| `is_active` | tinyint(1) |  |  | default `1` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `deleted_at` | timestamp | ya |  |  |

### `products`

Produk: barcode, harga beli/jual/grosir, HPP rata-rata, stok total (cache), min/maks, MOQ, FEFO, izin stok negatif.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `code` | varchar(30) |  | unik |  |
| `barcode` | varchar(64) | ya | unik |  |
| `name` | varchar(200) |  | indeks |  |
| `category_id` | bigint(20) unsigned |  | indeks | → `categories` |
| `subcategory_id` | bigint(20) unsigned | ya | indeks | → `categories` |
| `brand_id` | bigint(20) unsigned | ya | indeks | → `brands` |
| `unit_id` | bigint(20) unsigned |  | indeks | → `units` |
| `supplier_id` | bigint(20) unsigned | ya | indeks | → `suppliers` |
| `purchase_price` | decimal(16,2) |  |  | default `0.00` |
| `average_cost` | decimal(16,4) |  |  | default `0.0000` |
| `selling_price` | decimal(16,2) |  |  | default `0.00` |
| `wholesale_price` | decimal(16,2) | ya |  |  |
| `wholesale_min_qty` | decimal(14,3) | ya |  |  |
| `stock` | decimal(14,3) |  |  | default `0.000` |
| `min_stock` | decimal(14,3) |  |  | default `0.000` |
| `max_stock` | decimal(14,3) |  |  | default `0.000` |
| `safety_stock` | decimal(14,3) | ya |  |  |
| `min_order_qty` | decimal(14,3) |  |  | default `1.000` |
| `lead_time_days` | smallint(5) unsigned | ya |  |  |
| `storage_location` | varchar(100) | ya |  |  |
| `image` | varchar(255) | ya |  |  |
| `track_expiry` | tinyint(1) |  |  | default `0` |
| `allow_negative_stock` | tinyint(1) |  |  | default `0` |
| `is_active` | tinyint(1) |  |  | default `1` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `deleted_at` | timestamp | ya |  |  |

### `product_supplier`

Produk ↔ supplier alternatif + harga terakhir.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `supplier_id` | bigint(20) unsigned |  | indeks | → `suppliers` |
| `supplier_sku` | varchar(60) | ya |  |  |
| `last_price` | decimal(16,2) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `customers`

Pelanggan & member (poin, total belanja).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `code` | varchar(20) |  | unik |  |
| `name` | varchar(150) |  |  |  |
| `phone` | varchar(30) | ya | indeks |  |
| `email` | varchar(150) | ya |  |  |
| `address` | text | ya |  |  |
| `is_member` | tinyint(1) |  |  | default `0` |
| `member_no` | varchar(30) | ya | unik |  |
| `member_level` | enum('regular','silver','gold','platinum') |  |  | default `'regular'` |
| `member_since` | date | ya |  |  |
| `points` | int(11) |  |  | default `0` |
| `total_spent` | decimal(18,2) |  |  | default `0.00` |
| `is_active` | tinyint(1) |  |  | default `1` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |
| `deleted_at` | timestamp | ya |  |  |

## Persediaan

### `product_stocks`

Stok per produk per lokasi.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `location_id` | bigint(20) unsigned |  | indeks | → `locations` |
| `qty` | decimal(14,3) |  |  | default `0.000` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `stock_batches`

Batch penerimaan (no. batch, kedaluwarsa, sisa, harga pokok) — dasar FEFO.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `location_id` | bigint(20) unsigned |  | indeks | → `locations` |
| `batch_no` | varchar(60) |  |  |  |
| `expiry_date` | date | ya | indeks |  |
| `qty_initial` | decimal(14,3) |  |  |  |
| `qty_remaining` | decimal(14,3) |  |  |  |
| `unit_cost` | decimal(16,4) |  |  | default `0.0000` |
| `source_type` | varchar(60) | ya |  |  |
| `source_id` | bigint(20) unsigned | ya |  |  |
| `received_at` | timestamp |  |  | default `current_timestamp()` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `stock_movements`

Kartu stok: setiap perubahan (waktu, produk, jumlah bertanda, jenis, referensi, pengguna, stok sebelum/sesudah).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `location_id` | bigint(20) unsigned |  | indeks | → `locations` |
| `stock_batch_id` | bigint(20) unsigned | ya | indeks | → `stock_batches` |
| `type` | enum('opening','purchase_receipt','sale','sale_void','sale_return','adjustment_in','adjustment_out','opname','transfer_in','transfer_out','damaged','expired','supplier_return') |  | indeks |  |
| `qty` | decimal(14,3) |  |  |  |
| `stock_before` | decimal(14,3) |  |  |  |
| `stock_after` | decimal(14,3) |  |  |  |
| `unit_cost` | decimal(16,4) |  |  | default `0.0000` |
| `reference_type` | varchar(60) | ya | indeks |  |
| `reference_id` | bigint(20) unsigned | ya |  |  |
| `reference_no` | varchar(40) | ya |  |  |
| `notes` | varchar(255) | ya |  |  |
| `user_id` | bigint(20) unsigned | ya | indeks | → `users` |
| `created_at` | timestamp |  |  | default `current_timestamp()` |

### `stock_adjustments`

Dokumen stok masuk/keluar, penyesuaian, rusak, kedaluwarsa.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `adjustment_no` | varchar(30) |  | unik |  |
| `location_id` | bigint(20) unsigned |  | indeks | → `locations` |
| `type` | enum('adjustment','damaged','expired','stock_in','stock_out') |  |  |  |
| `reason` | varchar(255) |  |  |  |
| `user_id` | bigint(20) unsigned |  | indeks | → `users` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `stock_adjustment_items`

Rincian penyesuaian.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `stock_adjustment_id` | bigint(20) unsigned |  | indeks | → `stock_adjustments` |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `stock_batch_id` | bigint(20) unsigned | ya | indeks | → `stock_batches` |
| `qty` | decimal(14,3) |  |  |  |
| `unit_cost` | decimal(16,4) |  |  | default `0.0000` |
| `batch_no` | varchar(60) | ya |  |  |
| `expiry_date` | date | ya |  |  |
| `notes` | varchar(255) | ya |  |  |

### `stock_opnames`

Lembar stock opname.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `opname_no` | varchar(30) |  | unik |  |
| `location_id` | bigint(20) unsigned |  | indeks | → `locations` |
| `status` | enum('draft','completed','cancelled') |  |  | default `'draft'` |
| `snapshot_movement_id` | bigint(20) unsigned |  |  | default `0` |
| `notes` | text | ya |  |  |
| `user_id` | bigint(20) unsigned |  | indeks | → `users` |
| `completed_by` | bigint(20) unsigned | ya | indeks | → `users` |
| `completed_at` | timestamp | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `stock_opname_items`

Stok sistem vs fisik per produk.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `stock_opname_id` | bigint(20) unsigned |  | indeks | → `stock_opnames` |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `system_qty` | decimal(14,3) |  |  |  |
| `physical_qty` | decimal(14,3) | ya |  |  |
| `difference` | decimal(14,3) | ya |  |  |
| `notes` | varchar(255) | ya |  |  |

### `stock_transfers`

Transfer antar lokasi.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `transfer_no` | varchar(30) |  | unik |  |
| `from_location_id` | bigint(20) unsigned |  | indeks | → `locations` |
| `to_location_id` | bigint(20) unsigned |  | indeks | → `locations` |
| `notes` | text | ya |  |  |
| `user_id` | bigint(20) unsigned |  | indeks | → `users` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `stock_transfer_items`

Rincian transfer.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `stock_transfer_id` | bigint(20) unsigned |  | indeks | → `stock_transfers` |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `qty` | decimal(14,3) |  |  |  |

## Penjualan (POS)

### `cash_shifts`

Shift kasir: modal, saldo sistem, uang fisik, selisih.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `code` | varchar(30) |  | unik |  |
| `user_id` | bigint(20) unsigned |  | indeks | → `users` |
| `register_name` | varchar(50) |  |  | default `'Kasir 1'` |
| `opened_at` | timestamp |  |  |  |
| `opening_balance` | decimal(16,2) |  |  | default `0.00` |
| `closed_at` | timestamp | ya |  |  |
| `expected_cash` | decimal(16,2) | ya |  |  |
| `actual_cash` | decimal(16,2) | ya |  |  |
| `difference` | decimal(16,2) | ya |  |  |
| `closing_summary` | longtext | ya |  |  |
| `status` | enum('open','closed') |  | indeks | default `'open'` |
| `notes` | text | ya |  |  |
| `closed_by` | bigint(20) unsigned | ya | indeks | → `users` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `cash_movements`

Kas masuk/keluar di laci.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `cash_shift_id` | bigint(20) unsigned |  | indeks | → `cash_shifts` |
| `type` | enum('in','out') |  |  |  |
| `amount` | decimal(16,2) |  |  |  |
| `reason` | varchar(255) |  |  |  |
| `user_id` | bigint(20) unsigned |  | indeks | → `users` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `sales`

Header penjualan (client_uuid unik untuk idempotensi).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `invoice_no` | varchar(30) |  | unik |  |
| `client_uuid` | char(36) |  | unik |  |
| `cash_shift_id` | bigint(20) unsigned |  | indeks | → `cash_shifts` |
| `user_id` | bigint(20) unsigned |  | indeks | → `users` |
| `customer_id` | bigint(20) unsigned | ya | indeks | → `customers` |
| `location_id` | bigint(20) unsigned |  | indeks | → `locations` |
| `voucher_id` | bigint(20) unsigned | ya | indeks | → `vouchers` |
| `subtotal` | decimal(16,2) |  |  |  |
| `item_discount` | decimal(16,2) |  |  | default `0.00` |
| `promo_discount` | decimal(16,2) |  |  | default `0.00` |
| `transaction_discount` | decimal(16,2) |  |  | default `0.00` |
| `voucher_discount` | decimal(16,2) |  |  | default `0.00` |
| `points_discount` | decimal(16,2) |  |  | default `0.00` |
| `tax_amount` | decimal(16,2) |  |  | default `0.00` |
| `total` | decimal(16,2) |  |  |  |
| `paid_amount` | decimal(16,2) |  |  |  |
| `change_amount` | decimal(16,2) |  |  | default `0.00` |
| `cost_total` | decimal(18,4) |  |  | default `0.0000` |
| `points_earned` | int(11) |  |  | default `0` |
| `points_redeemed` | int(11) |  |  | default `0` |
| `status` | enum('completed','voided','partially_returned','returned') |  | indeks | default `'completed'` |
| `voided_by` | bigint(20) unsigned | ya | indeks | → `users` |
| `void_authorized_by` | bigint(20) unsigned | ya | indeks | → `users` |
| `voided_at` | timestamp | ya |  |  |
| `void_reason` | varchar(255) | ya |  |  |
| `print_count` | int(10) unsigned |  |  | default `0` |
| `notes` | text | ya |  |  |
| `created_at` | timestamp | ya | indeks |  |
| `updated_at` | timestamp | ya |  |  |

### `sale_items`

Baris penjualan (snapshot nama/harga, HPP, promo, retur).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `sale_id` | bigint(20) unsigned |  | indeks | → `sales` |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `promotion_id` | bigint(20) unsigned | ya | indeks | → `promotions` |
| `product_name` | varchar(200) |  |  |  |
| `barcode` | varchar(64) | ya |  |  |
| `qty` | decimal(14,3) |  |  |  |
| `unit_price` | decimal(16,2) |  |  |  |
| `price_type` | varchar(20) |  |  | default `'retail'` |
| `discount_amount` | decimal(16,2) |  |  | default `0.00` |
| `promo_discount` | decimal(16,2) |  |  | default `0.00` |
| `line_total` | decimal(16,2) |  |  |  |
| `unit_cost` | decimal(16,4) |  |  | default `0.0000` |
| `returned_qty` | decimal(14,3) |  |  | default `0.000` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `sale_payments`

Pembayaran (tunai, debit, kredit, QRIS, transfer, e-wallet; campuran).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `sale_id` | bigint(20) unsigned |  | indeks | → `sales` |
| `method` | enum('cash','debit','credit','qris','transfer','ewallet') |  |  |  |
| `amount` | decimal(16,2) |  |  |  |
| `reference` | varchar(100) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `held_sales`

Transaksi ditahan (hold).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `user_id` | bigint(20) unsigned |  | indeks | → `users` |
| `label` | varchar(100) |  |  |  |
| `customer_id` | bigint(20) unsigned | ya | indeks | → `customers` |
| `payload` | longtext |  |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `sale_returns`

Retur & refund pelanggan.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `return_no` | varchar(30) |  | unik |  |
| `sale_id` | bigint(20) unsigned |  | indeks | → `sales` |
| `cash_shift_id` | bigint(20) unsigned | ya | indeks | → `cash_shifts` |
| `user_id` | bigint(20) unsigned |  | indeks | → `users` |
| `authorized_by` | bigint(20) unsigned | ya | indeks | → `users` |
| `refund_amount` | decimal(16,2) |  |  |  |
| `refund_method` | enum('cash','debit','credit','qris','transfer','ewallet') |  |  |  |
| `restock` | tinyint(1) |  |  | default `1` |
| `reason` | varchar(255) |  |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `sale_return_items`

Rincian retur.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `sale_return_id` | bigint(20) unsigned |  | indeks | → `sale_returns` |
| `sale_item_id` | bigint(20) unsigned |  | indeks | → `sale_items` |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `qty` | decimal(14,3) |  |  |  |
| `refund_amount` | decimal(16,2) |  |  |  |
| `condition` | varchar(20) |  |  | default `'good'` |

### `promotions`

Promosi (persen, potongan, harga khusus, beli X gratis Y).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `code` | varchar(30) |  | unik |  |
| `name` | varchar(150) |  |  |  |
| `type` | enum('percent','fixed','special_price','bogo') |  |  |  |
| `scope` | enum('product','category') |  |  |  |
| `value` | decimal(16,2) |  |  | default `0.00` |
| `buy_qty` | int(10) unsigned | ya |  |  |
| `get_qty` | int(10) unsigned | ya |  |  |
| `min_qty` | decimal(14,3) |  |  | default `1.000` |
| `starts_at` | datetime |  |  |  |
| `ends_at` | datetime |  |  |  |
| `member_only` | tinyint(1) |  |  | default `0` |
| `is_active` | tinyint(1) |  |  | default `1` |
| `description` | text | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `promotion_items`

Sasaran promosi (produk/kategori).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `promotion_id` | bigint(20) unsigned |  | indeks | → `promotions` |
| `product_id` | bigint(20) unsigned | ya | indeks | → `products` |
| `category_id` | bigint(20) unsigned | ya | indeks | → `categories` |

### `vouchers`

Voucher belanja.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `code` | varchar(30) |  | unik |  |
| `name` | varchar(150) |  |  |  |
| `type` | enum('percent','fixed') |  |  |  |
| `value` | decimal(16,2) |  |  |  |
| `min_purchase` | decimal(16,2) |  |  | default `0.00` |
| `max_discount` | decimal(16,2) | ya |  |  |
| `quota` | int(10) unsigned | ya |  |  |
| `used` | int(10) unsigned |  |  | default `0` |
| `starts_at` | datetime |  |  |  |
| `ends_at` | datetime |  |  |  |
| `is_active` | tinyint(1) |  |  | default `1` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `point_transactions`

Mutasi poin member.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `customer_id` | bigint(20) unsigned |  | indeks | → `customers` |
| `sale_id` | bigint(20) unsigned | ya | indeks | → `sales` |
| `type` | enum('earn','redeem','reversal','adjustment') |  |  |  |
| `points` | int(11) |  |  |  |
| `balance_after` | int(11) |  |  |  |
| `description` | varchar(255) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `expenses`

Pengeluaran operasional.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `expense_no` | varchar(30) |  | unik |  |
| `date` | date |  | indeks |  |
| `category` | varchar(80) |  |  |  |
| `amount` | decimal(16,2) |  |  |  |
| `description` | varchar(255) |  |  |  |
| `cash_movement_id` | bigint(20) unsigned | ya | indeks | → `cash_movements` |
| `user_id` | bigint(20) unsigned |  | indeks | → `users` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

## Pembelian

### `purchase_requests`

Purchase request (manual/AI) + persetujuan.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `request_no` | varchar(30) |  | unik |  |
| `source` | enum('manual','ai') |  |  | default `'manual'` |
| `status` | enum('draft','submitted','approved','rejected','converted') |  | indeks | default `'draft'` |
| `notes` | text | ya |  |  |
| `requested_by` | bigint(20) unsigned |  | indeks | → `users` |
| `approved_by` | bigint(20) unsigned | ya | indeks | → `users` |
| `approved_at` | timestamp | ya |  |  |
| `rejection_reason` | varchar(255) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `purchase_request_items`

Rincian PR (jumlah diminta vs rekomendasi AI).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `purchase_request_id` | bigint(20) unsigned |  | indeks | → `purchase_requests` |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `supplier_id` | bigint(20) unsigned | ya | indeks | → `suppliers` |
| `qty` | decimal(14,3) |  |  |  |
| `ai_recommended_qty` | decimal(14,3) | ya |  |  |
| `estimated_price` | decimal(16,2) |  |  | default `0.00` |
| `notes` | varchar(255) | ya |  |  |

### `purchase_orders`

Purchase order + persetujuan manajer.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `po_no` | varchar(30) |  | unik |  |
| `supplier_id` | bigint(20) unsigned |  | indeks | → `suppliers` |
| `purchase_request_id` | bigint(20) unsigned | ya | indeks | → `purchase_requests` |
| `location_id` | bigint(20) unsigned |  | indeks | → `locations` |
| `order_date` | date |  |  |  |
| `expected_date` | date | ya |  |  |
| `status` | enum('draft','pending_approval','approved','rejected','partially_received','received','cancelled') |  | indeks | default `'draft'` |
| `subtotal` | decimal(16,2) |  |  | default `0.00` |
| `discount` | decimal(16,2) |  |  | default `0.00` |
| `tax` | decimal(16,2) |  |  | default `0.00` |
| `total` | decimal(16,2) |  |  | default `0.00` |
| `notes` | text | ya |  |  |
| `created_by` | bigint(20) unsigned |  | indeks | → `users` |
| `approved_by` | bigint(20) unsigned | ya | indeks | → `users` |
| `approved_at` | timestamp | ya |  |  |
| `rejection_reason` | varchar(255) | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `purchase_order_items`

Rincian PO (dipesan vs diterima).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `purchase_order_id` | bigint(20) unsigned |  | indeks | → `purchase_orders` |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `qty_ordered` | decimal(14,3) |  |  |  |
| `qty_received` | decimal(14,3) |  |  | default `0.000` |
| `unit_cost` | decimal(16,2) |  |  |  |
| `subtotal` | decimal(16,2) |  |  |  |

### `goods_receipts`

Penerimaan barang.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `receipt_no` | varchar(30) |  | unik |  |
| `purchase_order_id` | bigint(20) unsigned |  | indeks | → `purchase_orders` |
| `supplier_id` | bigint(20) unsigned |  | indeks | → `suppliers` |
| `location_id` | bigint(20) unsigned |  | indeks | → `locations` |
| `supplier_delivery_no` | varchar(60) | ya |  |  |
| `received_date` | date |  |  |  |
| `total` | decimal(16,2) |  |  | default `0.00` |
| `notes` | text | ya |  |  |
| `received_by` | bigint(20) unsigned |  | indeks | → `users` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `goods_receipt_items`

Rincian penerimaan (batch, kedaluwarsa, ditolak).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `goods_receipt_id` | bigint(20) unsigned |  | indeks | → `goods_receipts` |
| `purchase_order_item_id` | bigint(20) unsigned |  | indeks | → `purchase_order_items` |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `stock_batch_id` | bigint(20) unsigned | ya | indeks | → `stock_batches` |
| `qty_received` | decimal(14,3) |  |  |  |
| `qty_rejected` | decimal(14,3) |  |  | default `0.000` |
| `unit_cost` | decimal(16,2) |  |  |  |
| `batch_no` | varchar(60) | ya |  |  |
| `expiry_date` | date | ya |  |  |
| `notes` | varchar(255) | ya |  |  |

### `purchase_invoices`

Invoice/utang supplier.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `invoice_no` | varchar(30) |  | unik |  |
| `supplier_invoice_no` | varchar(60) | ya |  |  |
| `supplier_id` | bigint(20) unsigned |  | indeks | → `suppliers` |
| `purchase_order_id` | bigint(20) unsigned | ya | indeks | → `purchase_orders` |
| `goods_receipt_id` | bigint(20) unsigned | ya | indeks | → `goods_receipts` |
| `invoice_date` | date |  |  |  |
| `due_date` | date |  |  |  |
| `total` | decimal(16,2) |  |  |  |
| `paid_amount` | decimal(16,2) |  |  | default `0.00` |
| `return_credit` | decimal(16,2) |  |  | default `0.00` |
| `status` | enum('unpaid','partial','paid') |  | indeks | default `'unpaid'` |
| `user_id` | bigint(20) unsigned |  | indeks | → `users` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `supplier_payments`

Pembayaran supplier.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `payment_no` | varchar(30) |  | unik |  |
| `supplier_id` | bigint(20) unsigned |  | indeks | → `suppliers` |
| `purchase_invoice_id` | bigint(20) unsigned |  | indeks | → `purchase_invoices` |
| `payment_date` | date |  |  |  |
| `amount` | decimal(16,2) |  |  |  |
| `method` | enum('cash','transfer','giro','other') |  |  | default `'transfer'` |
| `reference` | varchar(100) | ya |  |  |
| `user_id` | bigint(20) unsigned |  | indeks | → `users` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `purchase_returns`

Retur ke supplier.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `return_no` | varchar(30) |  | unik |  |
| `supplier_id` | bigint(20) unsigned |  | indeks | → `suppliers` |
| `goods_receipt_id` | bigint(20) unsigned | ya | indeks | → `goods_receipts` |
| `purchase_invoice_id` | bigint(20) unsigned | ya | indeks | → `purchase_invoices` |
| `location_id` | bigint(20) unsigned |  | indeks | → `locations` |
| `return_date` | date |  |  |  |
| `total` | decimal(16,2) |  |  | default `0.00` |
| `reason` | varchar(255) |  |  |  |
| `user_id` | bigint(20) unsigned |  | indeks | → `users` |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `purchase_return_items`

Rincian retur supplier.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `purchase_return_id` | bigint(20) unsigned |  | indeks | → `purchase_returns` |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `qty` | decimal(14,3) |  |  |  |
| `unit_cost` | decimal(16,2) |  |  |  |
| `subtotal` | decimal(16,2) |  |  |  |

## Kecerdasan Buatan

### `ai_jobs`

Job AI (train/retrain/predict/compare) & progres.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `job_uuid` | varchar(40) |  | unik |  |
| `type` | enum('train','retrain','predict','compare') |  |  |  |
| `status` | enum('queued','running','success','failed') |  | indeks | default `'queued'` |
| `params` | longtext | ya |  |  |
| `total_products` | int(10) unsigned |  |  | default `0` |
| `processed_products` | int(10) unsigned |  |  | default `0` |
| `message` | text | ya |  |  |
| `user_id` | bigint(20) unsigned | ya | indeks | → `users` |
| `started_at` | timestamp | ya |  |  |
| `finished_at` | timestamp | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `ai_model_runs`

Hasil evaluasi tiap model per produk + versi, hash data, seed, artefak.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `ai_job_id` | bigint(20) unsigned | ya | indeks | → `ai_jobs` |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `model_type` | varchar(30) |  |  |  |
| `model_version` | varchar(40) |  |  |  |
| `train_start` | date |  |  |  |
| `train_end` | date |  |  |  |
| `test_start` | date | ya |  |  |
| `test_end` | date | ya |  |  |
| `n_observations` | int(10) unsigned |  |  |  |
| `mae` | decimal(14,4) | ya |  |  |
| `rmse` | decimal(14,4) | ya |  |  |
| `mape` | decimal(10,4) | ya |  |  |
| `smape` | decimal(10,4) | ya |  |  |
| `is_selected` | tinyint(1) |  | indeks | default `0` |
| `status` | varchar(20) |  |  | default `'ok'` |
| `status_message` | varchar(255) | ya |  |  |
| `params` | longtext | ya |  |  |
| `data_hash` | varchar(64) | ya |  |  |
| `random_seed` | int(10) unsigned | ya |  |  |
| `artifact_path` | varchar(255) | ya |  |  |
| `test_actual` | longtext | ya |  |  |
| `test_predicted` | longtext | ya |  |  |
| `created_at` | timestamp | ya |  |  |
| `updated_at` | timestamp | ya |  |  |

### `ai_forecasts`

Prediksi harian 30 hari + interval.

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `ai_job_id` | bigint(20) unsigned | ya | indeks | → `ai_jobs` |
| `ai_model_run_id` | bigint(20) unsigned | ya | indeks | → `ai_model_runs` |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `model_type` | varchar(30) |  |  |  |
| `forecast_date` | date |  |  |  |
| `predicted_qty` | decimal(14,3) |  |  |  |
| `lower_qty` | decimal(14,3) | ya |  |  |
| `upper_qty` | decimal(14,3) | ya |  |  |
| `generated_at` | timestamp |  |  |  |

### `ai_recommendations`

Rekomendasi stok (SS, ROP, jumlah pesan, kelas pergerakan, tren).

| Kolom | Tipe | Null | Kunci | Keterangan |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  | PK |  |
| `ai_job_id` | bigint(20) unsigned | ya | indeks | → `ai_jobs` |
| `product_id` | bigint(20) unsigned |  | indeks | → `products` |
| `model_type` | varchar(30) |  |  |  |
| `generated_at` | timestamp |  | indeks |  |
| `forecast_7d` | decimal(14,3) |  |  | default `0.000` |
| `forecast_14d` | decimal(14,3) |  |  | default `0.000` |
| `forecast_30d` | decimal(14,3) |  |  | default `0.000` |
| `avg_daily_demand` | decimal(14,4) |  |  | default `0.0000` |
| `demand_std` | decimal(14,4) |  |  | default `0.0000` |
| `lead_time_days` | smallint(5) unsigned |  |  |  |
| `review_period_days` | smallint(5) unsigned |  |  |  |
| `safety_stock` | decimal(14,3) |  |  | default `0.000` |
| `reorder_point` | decimal(14,3) |  |  | default `0.000` |
| `stock_on_hand` | decimal(14,3) |  |  | default `0.000` |
| `on_order_qty` | decimal(14,3) |  |  | default `0.000` |
| `recommended_qty` | decimal(14,3) |  |  | default `0.000` |
| `days_of_cover` | decimal(10,2) | ya |  |  |
| `movement_class` | varchar(20) | ya |  |  |
| `trend` | varchar(20) | ya |  |  |
| `trend_pct` | decimal(10,2) | ya |  |  |
| `stockout_risk` | tinyint(1) |  |  | default `0` |
| `overstock` | tinyint(1) |  |  | default `0` |
| `data_quality` | varchar(20) |  |  | default `'ok'` |
| `explanation` | text | ya |  |  |
