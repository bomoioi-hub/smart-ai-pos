# Panduan Petugas Gudang

Petugas gudang menerima barang, menjaga keakuratan stok, melakukan stock opname, serta mengelola barang rusak dan kedaluwarsa.

## Menerima barang

Ketika supplier datang, buka **Penerimaan Barang** dan cari PO-nya di daftar "PO menunggu penerimaan". Klik **Terima**, lalu cocokkan barang fisik dengan PO. Isi jumlah yang diterima, jumlah yang ditolak (rusak atau tidak sesuai), **nomor batch**, dan **tanggal kedaluwarsa** untuk produk bertanda exp (wajib diisi). Isi juga nomor surat jalan dan nomor invoice supplier. Kolom **Cocok?** memberi tahu bila jumlah kurang atau lebih dari PO. Barang yang datang kurang boleh diterima sebagian; sisanya dapat diterima saat pengiriman berikutnya ([Panduan §13](../06-panduan-pengguna.md#13-penerimaan-barang)).

![Penerimaan barang](../../screenshots/20-penerimaan-barang.png)

## Mengisi rak dari gudang

Gunakan **Transfer Stok** dari *Gudang Utama* ke *Area Penjualan (Display)*. Kasir hanya dapat menjual barang yang ada di lokasi kasir.

## Barang rusak & kedaluwarsa

Buka **Batch & Kedaluwarsa** setiap hari. Baris kuning berarti batch akan kedaluwarsa dalam 30 hari; letakkan barang tersebut di depan rak atau laporkan ke admin untuk dipromosikan. Baris merah berarti batch sudah kedaluwarsa; klik **Keluarkan** untuk mencatatnya sebagai barang kedaluwarsa. Barang pecah atau rusak dicatat di **Stok Masuk/Keluar → Barang Rusak** beserta alasannya.

![Batch](../../screenshots/23-batch-kedaluwarsa.png)

## Stock opname

Lakukan opname rutin, misalnya per kategori setiap minggu dan seluruh toko setiap bulan ([§15](../06-panduan-pengguna.md#15-stock-opname)). Buat lembar hitung, cetak, lalu hitung barang. Isi hasilnya di layar (scan barcode untuk langsung menuju produk), simpan, periksa ulang produk yang selisihnya besar, kemudian minta admin atau Anda sendiri menekan **Selesaikan & Sesuaikan Stok**.

## Retur ke supplier

Barang yang tidak layak dari supplier dicatat di **Retur Supplier**. Pilih supplier dan, bila perlu, invoice yang akan dipotong. Stok berkurang otomatis.

## Kartu stok

Bila ada selisih, buka **Stok & Kartu Stok** lalu klik **Kartu** pada produk tersebut. Seluruh pergerakan tercatat lengkap dengan waktu, jenis, referensi, batch, dan nama petugas.
