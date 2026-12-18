# Panduan Petugas Pembelian

Petugas pembelian memastikan barang tersedia tanpa menumpuk stok berlebih, dengan bantuan rekomendasi AI.

## Rutin harian

Mulailah dari **Kecerdasan Buatan → Rekomendasi Pembelian** dengan filter **Perlu dipesan** atau **Berisiko kehabisan**. Untuk setiap produk, periksa kolom *Stok*, *Dlm jalan* (barang yang sudah dipesan tetapi belum datang), *Lead*, *ROP*, dan *Tercukupi* (perkiraan berapa hari stok bertahan). Klik ⓘ untuk membaca alasan angka rekomendasi ([Panduan §19](../06-panduan-pengguna.md#19-rekomendasi-pembelian)).

![Rekomendasi AI](../../screenshots/33-rekomendasi-ai.png)

Centang produk yang akan dipesan, sesuaikan jumlahnya dengan pertimbangan Anda (rencana promosi, kondisi gudang, atau penawaran supplier), lalu klik **Buat Purchase Request dari yang dipilih**. Periksa PR yang terbentuk, kemudian **Ajukan ke Manajer**. Setelah PR disetujui, klik **Buat PO per Supplier**, periksa harga di setiap PO, lalu **Ajukan Persetujuan**. Cetak PO yang sudah disetujui dan kirimkan ke supplier.

AI hanya memberi saran; keputusan dan persetujuan tetap di tangan manusia. Bila Anda tidak setuju dengan rekomendasi, ubah jumlahnya. Sistem menyimpan angka rekomendasi AI di samping keputusan Anda, sehingga keduanya dapat dievaluasi kemudian.

## Supplier

Kelola data supplier di **Master Data → Supplier**, termasuk kontak, **lead time** (dipakai AI untuk menghitung kapan harus memesan) dan **termin pembayaran** (dipakai untuk jatuh tempo invoice). Halaman detail supplier menampilkan riwayat PO, tagihan yang belum lunas, dan produk yang disediakan.

![Supplier](../../screenshots/28-supplier.png)

## Invoice & pembayaran

Invoice terbentuk otomatis saat gudang menerima barang. Buka **Invoice & Pembayaran** untuk melihat total utang dan tagihan yang lewat jatuh tempo, lalu catat pembayaran beserta nomor bukti transfer.

## Laporan

Gunakan **Laporan Persediaan** (di bawah minimum, kosong, berlebih, fast/slow moving) dan **Laporan AI** (kebutuhan stok, rekomendasi pembelian) untuk merencanakan pembelian mingguan dan bulanan.
