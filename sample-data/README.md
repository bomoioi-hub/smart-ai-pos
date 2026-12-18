# Contoh Data (Dummy)

Seluruh berkas di folder ini berisi **data rekaan untuk demonstrasi**: bukan data transaksi, pelanggan, atau supplier asli.

| Berkas | Isi |
|---|---|
| `template-import-produk.xlsx` | Template kosong untuk import produk (menu **Produk → Import Excel**) dengan satu baris contoh dan keterangan setiap kolom. |
| `contoh-produk-dummy.xlsx` | 70 produk swalayan rekaan (kategori, merek, harga, stok minimum/maksimum, barcode EAN-13 internal awalan 20). Format sama dengan hasil **Export Excel**, sehingga dapat langsung diimpor. |

Saat diuji, `contoh-produk-dummy.xlsx` diimpor ulang ke database demo dengan hasil 70 produk diperbarui dan 0 gagal.

Data demo yang lebih lengkap (produk, supplier, pelanggan, promosi, dan riwayat penjualan 365 hari yang konsisten dengan kartu stok) tidak disimpan sebagai berkas, melainkan dibuat oleh *seeder*:

```
php artisan migrate:fresh --seed                     # data dasar + produk demo
php artisan demo:history --days=365                  # riwayat penjualan untuk melatih AI
```

Jangan menjalankan perintah di atas pada database produksi karena `migrate:fresh` menghapus seluruh tabel.
