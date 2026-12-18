# Panduan Manajer

Manajer memantau kinerja toko, menyetujui pembelian, memantau prediksi AI, dan memberi otorisasi untuk tindakan sensitif di kasir.

## Persetujuan

PR dan PO yang menunggu persetujuan muncul di ikon lonceng dan di kartu **Menunggu persetujuan** pada dashboard. Buka dokumennya, periksa barang, jumlah, harga, dan total, lalu klik **Setujui**, atau isi alasan dan klik **Tolak** ([Panduan §12](../06-panduan-pengguna.md#12-pembelian-barang)). Untuk PR yang dibuat dari rekomendasi AI, kolom **Rekomendasi AI** menunjukkan saran sistem di samping jumlah yang diminta petugas. Bandingkan keduanya sebelum menyetujui. Anda tidak dapat menyetujui PO yang Anda buat sendiri.

![Persetujuan PO](../../screenshots/19-po-persetujuan.png)

## Otorisasi di kasir

Saat kasir melakukan void, retur, atau memberi diskon di atas batas, sistem meminta username dan PIN supervisor. Masukkan username Anda dan PIN (diatur di menu profil). Setiap otorisasi, baik berhasil maupun gagal, tercatat di audit log atas nama Anda, jadi jangan membagikan PIN.

## AI

Buka **Dashboard AI** setiap pagi ([§16](../06-panduan-pengguna.md#16-penggunaan-ai)–[§19](../06-panduan-pengguna.md#19-rekomendasi-pembelian)). Perhatikan produk **berisiko kehabisan** dan **perlu dipesan**, lalu pastikan petugas pembelian menindaklanjutinya. Produk **overstock** dan **slow moving** dapat menjadi kandidat promosi. Jalankan **Retrain Model** seminggu sekali di luar jam ramai, dan **Generate Prediction** bila ingin memperbarui prediksi saat itu juga. Pantau akurasi model di **Perbandingan Model** dan pada bagian "Prediksi vs penjualan aktual" di halaman produk.

![Dashboard AI](../../screenshots/32-dashboard-ai.png)

## Laporan & shift

Laporan penjualan per kasir menunjukkan jumlah void, diskon manual, refund, dan selisih kas setiap kasir; selisih kas yang berulang perlu ditindaklanjuti. Menu **Shift & Kas** menampilkan semua shift beserta rekonsiliasinya. Laporan keuangan menampilkan pendapatan, HPP, laba kotor, diskon, pajak, pengeluaran, dan arus kas. Semua laporan dapat diekspor ke PDF atau Excel ([§20](../06-panduan-pengguna.md#20-laporan)).
