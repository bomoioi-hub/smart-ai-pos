# Panduan Admin Swalayan

Admin Swalayan mengelola data master dan operasional sehari-hari: produk, harga, stok, supplier, pembelian, pelanggan, promosi, dan pegawai operasional, serta membaca laporan.

## Rutin harian

Mulailah hari dengan memeriksa **Dashboard** dan ikon lonceng untuk melihat produk habis atau hampir habis, batch yang mendekati kedaluwarsa, dan PO yang siap diterima. Perbarui harga di **Produk** bila ada perubahan dari supplier; setiap perubahan harga tercatat di audit log. Pastikan barang yang datang sudah diterima petugas gudang dan invoice supplier yang jatuh tempo sudah dibayar.

## Produk

Tambah produk baru satu per satu ([Panduan §8](../06-panduan-pengguna.md#8-input-produk)) atau secara massal lewat **Import Excel** ([§9](../06-panduan-pengguna.md#9-import-produk)). Untuk perubahan harga massal, gunakan **Export Excel**, ubah kolom harga di Excel, lalu impor kembali. Cetak label harga rak lewat **Cetak Barcode**. Atur stok minimum dan maksimum secara realistis; dashboard AI dapat membantu menentukannya. Isi MOQ sesuai ketentuan supplier.

![Produk](../../screenshots/06-produk.png)

## Promosi & pelanggan

Buat promosi di **Promosi & Voucher**: diskon persen, potongan nominal per unit, harga khusus (bisa khusus member), atau beli X gratis Y, untuk produk tertentu maupun seluruh kategori, dengan periode yang ditentukan. Voucher dapat diberi minimal belanja, batas potongan, dan kuota. Setelah promo berakhir, nilai hasilnya di **Laporan → Efektivitas Promosi**. Daftarkan member di **Pelanggan & Member**, atau biarkan kasir mendaftarkan member langsung dari layar kasir.

![Promosi](../../screenshots/30-promosi.png)

## Stok & pembelian

Admin dapat melakukan stok masuk/keluar, penyesuaian, opname, dan transfer ([§14](../06-panduan-pengguna.md#14-manajemen-stok), [§15](../06-panduan-pengguna.md#15-stock-opname)), serta membuat PR/PO, mencatat penerimaan, invoice, pembayaran, dan retur supplier ([§12](../06-panduan-pengguna.md#12-pembelian-barang)). Persetujuan PR dan PO tetap dilakukan oleh Manajer.

## Pegawai

Di **Sistem → Pengguna**, admin dapat menambah, mengubah, atau menonaktifkan kasir, petugas gudang, petugas pembelian, dan manajer. Admin tidak dapat membuat atau mengubah akun Super Admin.

## Laporan

Admin dapat membuka semua laporan, termasuk keuangan, dan mengekspornya ke PDF, Excel, atau mencetaknya. Catat pengeluaran operasional (listrik, sewa, gaji) di **Laporan → Pengeluaran** agar laba operasional akurat.
