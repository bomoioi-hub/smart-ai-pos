# Buku Panduan Pengguna SMARTMART AI POS

Buku panduan ini menjelaskan pemakaian SMARTMART AI POS dari instalasi sampai operasional harian. Setiap bab berdiri sendiri, sehingga Anda dapat langsung membuka bab yang dibutuhkan. Panduan ringkas yang disusun menurut tugas masing-masing peran tersedia di folder [`panduan-peran/`](panduan-peran/). Seluruh tangkapan layar diambil dari aplikasi yang berjalan dengan data demo.

**Daftar isi**: 1 Instalasi · 2 Konfigurasi XAMPP · 3 Konfigurasi Python · 4 Membuat database · 5 Login pertama · 6 Nama & logo swalayan · 7 Pengguna & hak akses · 8 Input produk · 9 Import produk · 10 Barcode · 11 Operasional kasir · 12 Pembelian barang · 13 Penerimaan barang · 14 Manajemen stok · 15 Stock opname · 16 Penggunaan AI · 17 Training LSTM · 18 Membaca hasil prediksi · 19 Rekomendasi pembelian · 20 Laporan · 21 Backup & restore · 22 Troubleshooting

---

## 1. Instalasi aplikasi

Instalasi dijelaskan secara rinci di [Panduan Instalasi](01-instalasi.md). Ringkasnya, Anda memasang XAMPP, mengekstrak paket rilis ke `C:\xampp\htdocs\smartmart-ai-pos`, menjalankan `installation\install-windows.bat`, kemudian memasang layanan AI dengan `installation\setup-ai.bat` dan menyalakannya dengan `installation\run-ai.bat`. Seluruh proses hanya perlu dilakukan sekali.

## 2. Konfigurasi XAMPP

Pastikan Apache dan MySQL berstatus **Running** (hijau) di XAMPP Control Panel setiap kali toko buka. Agar keduanya otomatis menyala bersama Windows, jalankan XAMPP Control Panel sebagai Administrator, klik tombol **Config**, lalu centang **Autostart** untuk Apache dan MySQL. Ekstensi PHP yang wajib aktif (`gd`, `zip`, `intl`, `mbstring`, `fileinfo`, `pdo_mysql`) dijelaskan pada bab 2 Panduan Instalasi. Untuk memakai aplikasi dari komputer kasir lain di jaringan toko, ikuti [Panduan LAN](02-jaringan-lan.md).

## 3. Konfigurasi Python

Layanan AI memerlukan Python 3.10–3.13. Skrip `setup-ai.bat` membuat *virtual environment* terpisah di `ai-service\.venv`, sehingga tidak mengganggu instalasi Python lain di komputer. Layanan AI membaca konfigurasi database dan token dari file `.env` utama aplikasi, sehingga Anda tidak perlu mengisi konfigurasi dua kali. Saat layanan AI berjalan, jendela `run-ai.bat` menampilkan log permintaan. Bila jendela itu ditutup, kasir dan laporan tetap berjalan normal; hanya Dashboard AI yang menampilkan status "tidak aktif".

## 4. Membuat database

Skrip instalasi membuat database `smartmart` dan seluruh tabelnya secara otomatis. Untuk membuatnya secara manual lewat phpMyAdmin (http://localhost/phpmyadmin), klik **New**, isi nama `smartmart`, pilih *collation* `utf8mb4_unicode_ci`, klik **Create**, lalu jalankan `php artisan migrate --seed` dari folder aplikasi. Struktur seluruh tabel dijelaskan di [Dokumentasi Database](03-database.md).

## 5. Login pertama

Buka alamat aplikasi di browser (Chrome, Edge, atau Firefox) lalu masuk dengan akun `superadmin` dan kata sandi `password123`.

![Halaman login](../screenshots/01-login.png)

Setelah masuk, segera klik nama Anda di pojok kanan atas, pilih **Profil & Kata Sandi**, lalu ganti kata sandi dan PIN otorisasi. Lakukan hal yang sama untuk seluruh akun awal, atau nonaktifkan akun yang tidak dipakai. Lima kali salah memasukkan kata sandi (jumlahnya dapat diatur) akan mengunci login akun tersebut selama 15 menit, dan setiap login, logout, maupun percobaan login gagal tercatat di audit log.

Halaman pertama setelah login adalah **Dashboard**. Isinya menyesuaikan hak akses: kasir hanya melihat angka transaksinya sendiri, sedangkan manajer dan admin melihat penjualan, laba kotor, nilai persediaan, produk hampir habis, persetujuan yang menunggu, grafik harian, bulanan, dan pergerakan stok, produk terlaris dan kurang laku, serta ringkasan prediksi AI. Ikon lonceng di kanan atas menampilkan notifikasi stok kritis, barang mendekati kedaluwarsa, dan dokumen yang menunggu persetujuan.

![Dashboard](../screenshots/02-dashboard.png)

## 6. Pengaturan nama dan logo swalayan

Menu ini khusus Super Admin. Buka **Sistem → Identitas & Pengaturan**. Pada tab **Identitas Swalayan**, isi nama aplikasi, nama swalayan, nama cabang, alamat, telepon, email, dan NPWP, lalu unggah logo (PNG/JPG/WEBP, maksimal 1 MB, sebaiknya persegi) dan favicon. Klik **Simpan Pengaturan**. Nama dan logo baru langsung tampil di halaman login, sidebar, navbar, struk, laporan PDF, laporan Excel, dan seluruh halaman cetak. Untuk kembali ke logo bawaan, centang **Kembalikan ke logo default**.

![Identitas swalayan](../screenshots/03-identitas.png)

Tab lain pada halaman yang sama mengatur **Struk** (lebar 58/80 mm, logo, teks footer), **Pajak & Format** (PPN aktif/tidak, tarif, harga termasuk pajak atau belum, format tanggal dan jam), **Kasir & Loyalitas** (nilai poin, batas diskon kasir tanpa otorisasi, kewajiban otorisasi void/retur, batas percobaan login), **Parameter AI**, dan **Backup Otomatis**. Tautan **Hari Libur** berisi kalender libur yang dipakai model AI.

## 7. Pengaturan pengguna

Buka **Sistem → Pengguna**, lalu klik **Tambah Pengguna**. Isi nama, username, peran, dan kata sandi awal (minimal delapan karakter, kombinasi huruf dan angka). Untuk supervisor yang bertugas menyetujui void, retur, atau diskon besar di kasir, isi juga **PIN otorisasi** 4–8 digit. Pengguna dapat dinonaktifkan tanpa dihapus; pengguna nonaktif langsung keluar dari sesi yang sedang berjalan. Penghapusan pengguna bersifat arsip, sehingga riwayat transaksinya tetap ada. Admin Swalayan dapat mengelola pegawai operasional, tetapi tidak dapat membuat atau mengubah akun Super Admin.

![Pengguna](../screenshots/04-pengguna.png)

Hak akses diatur di **Sistem → Hak Akses**. Aplikasi menyediakan enam peran bawaan (Super Admin, Admin Swalayan, Manajer, Kasir, Petugas Gudang, Petugas Pembelian), dan Anda dapat menambah peran baru. Klik **Atur** pada sebuah peran untuk mencentang hak aksesnya per kelompok; sakelar di pojok setiap kartu mencentang semua hak dalam kelompok itu. Perubahan berlaku pada permintaan berikutnya dari pengguna terkait dan tercatat di audit log. Super Admin selalu memiliki seluruh hak akses.

![Hak akses](../screenshots/05-hak-akses.png)

## 8. Input produk

Buka **Master Data → Produk**, lalu klik **Tambah Produk**.

![Form produk](../screenshots/07-form-produk.png)

Isian yang wajib adalah nama, kategori, satuan, harga beli, harga jual, stok minimum, stok maksimum, dan MOQ. Kode produk dibuat otomatis bila dikosongkan. Barcode dapat di-scan langsung dari kemasan atau dibuat dengan tombol **Generate EAN-13**. Margin dan laba per unit dihitung saat Anda mengetik harga; bila harga jual di bawah harga beli, Anda diminta mencentang konfirmasi. Harga grosir berlaku otomatis di kasir ketika jumlah beli mencapai **Min. qty grosir**.

Centang **Memiliki tanggal kedaluwarsa** untuk barang yang perlu FEFO (makanan, minuman, susu, dan sejenisnya). Untuk barang seperti ini, tanggal kedaluwarsa wajib diisi setiap kali barang masuk, dan kasir otomatis menjual batch dengan tanggal kedaluwarsa terdekat lebih dulu. **Izinkan stok negatif** adalah izin khusus untuk barang yang boleh tetap dijual walau stok sistem habis, misalnya barang titipan; selain itu sistem menolak penjualan melebihi stok. **Stok awal** dapat diisi saat membuat produk dan langsung tercatat di kartu stok.

Halaman detail produk menampilkan barcode, harga dan HPP rata-rata, stok per lokasi, batch aktif menurut urutan FEFO, pergerakan stok terakhir, dan ringkasan prediksi AI.

![Detail produk](../screenshots/08-detail-produk.png)

Produk yang masih memiliki stok tidak dapat dihapus. Kosongkan stoknya terlebih dahulu lewat penyesuaian atau retur, atau cukup nonaktifkan produk tersebut. Penghapusan bersifat arsip sehingga laporan lama tetap utuh. Setiap perubahan harga dicatat di audit log lengkap dengan harga lama dan harga baru.

Kategori dan subkategori, merek, serta satuan dikelola di **Master Data → Kategori, Merek, Satuan**. Centang **Boleh jumlah desimal** pada satuan untuk barang timbang seperti kg atau liter.

## 9. Import produk

Pada halaman Produk, klik **Import Excel**, lalu unduh **template import**. Isi satu baris per produk. Bila kolom Kode dikosongkan, produk baru dibuat dengan kode dan barcode otomatis. Bila Kode atau Barcode sudah terdaftar, data produk tersebut diperbarui. Kategori, subkategori, dan merek yang belum ada akan dibuat otomatis, sedangkan nama satuan harus sudah terdaftar. Unggah berkas .xlsx, dan sistem melaporkan jumlah produk baru, jumlah produk diperbarui, serta baris yang gagal beserta alasannya. Stok tidak diubah lewat import; gunakan Stok Masuk atau Penerimaan Barang. Tombol **Export Excel** menghasilkan berkas dengan format yang sama, sehingga Anda dapat mengekspor, mengubah harga secara massal di Excel, lalu mengimpornya kembali.

## 10. Pengaturan barcode

Scanner barcode USB bekerja seperti keyboard dan tidak memerlukan driver. Barcode yang dibuat aplikasi memakai format EAN-13 dengan awalan 20–29, yaitu rentang yang dicadangkan GS1 untuk kode internal toko, sehingga tidak bentrok dengan barcode pabrik. Untuk mencetak label rak atau stiker, buka **Produk → Cetak Barcode**, scan atau cari produk, tentukan jumlah label, pilih ukuran (kecil untuk rak, sedang, besar), centang **Tampilkan harga** bila perlu, lalu klik **Pratinjau & Cetak**.

![Cetak label barcode](../screenshots/09-cetak-label.png)

## 11. Operasional kasir

**Buka kasir.** Pada awal shift, kasir membuka menu **Kasir (POS)**, mengisi nama mesin kasir dan modal awal di laci, lalu klik **Buka Kasir & Mulai Transaksi**. Setiap kasir memiliki shift sendiri.

![Buka kasir](../screenshots/10-buka-kasir.png)

**Transaksi.** Arahkan kursor ke kolom scan (tombol **F2**), lalu scan barcode. Produk langsung masuk ke keranjang, dan scan ulang menambah jumlahnya. Untuk produk tanpa barcode, ketik sebagian nama lalu pilih dengan panah dan Enter. Untuk memasukkan beberapa unit sekaligus, isi kotak jumlah di sebelah kolom scan (**F3**) sebelum men-scan. Jumlah juga dapat diubah dengan tombol −/+ atau dengan mengetik langsung; tombol `+`, `-`, dan `Delete` bekerja pada baris yang dipilih. Promosi (diskon persen, potongan, harga khusus, beli X gratis Y) dan harga grosir diterapkan otomatis dan ditampilkan di bawah nama produk. Bila satu produk terkena beberapa promosi, sistem memakai potongan terbesar.

![Keranjang kasir](../screenshots/11-kasir-keranjang.png)

Tekan **F4** untuk memilih pelanggan atau member. Member mendapat poin (bawaan 1 poin per Rp10.000) dan dapat menukar poin lewat tombol **Tukar Poin**. Diskon per item (klik ikon ⊕ di kolom Diskon) dan diskon transaksi (**F6**) dapat diisi dalam rupiah atau persen. Diskon di atas batas kasir (bawaan 10%) meminta username dan PIN supervisor. Tombol **Voucher** menerapkan kode voucher.

**Pembayaran.** Tekan **F9**. Tombol uang tunai cepat mengisi nominal secara otomatis. Untuk pembayaran campuran, misalnya sebagian QRIS dan sebagian tunai, klik **Pembayaran campuran**. QRIS, debit, kredit, transfer, dan e-wallet dicatat sebagai metode pembayaran beserta nomor referensinya. Kembalian dihitung otomatis dan hanya dapat berasal dari pembayaran tunai. Tekan **Enter** untuk menyelesaikan; struk tercetak otomatis ke printer bawaan.

![Pembayaran](../screenshots/12-kasir-pembayaran.png)

Bila jaringan terputus tepat saat menekan Selesaikan, cukup tekan lagi. Setiap keranjang memiliki kode unik, sehingga sistem tidak akan mencatat transaksi atau memotong stok dua kali.

**Struk.** Tersedia format thermal 58 mm dan 80 mm, berisi logo, identitas toko, rincian barang, promo, pajak, pembayaran, poin member, dan footer.

![Struk 58 mm](../screenshots/13b-struk-58mm.png)

**Hold & resume.** Tekan **F8** untuk menahan transaksi (misalnya pelanggan kembali mengambil barang) dan **F7** untuk melanjutkannya.

**Riwayat, cetak ulang, void, retur.** Menu **Riwayat Transaksi** menampilkan transaksi milik kasir sendiri; manajer dan admin melihat semua transaksi. Buka detail transaksi untuk **Cetak Ulang** (tercatat di audit log dan bertanda "CETAK ULANG"), **Void** (membatalkan seluruh transaksi selama shift masih buka), atau **Retur/Refund** (sebagian atau seluruh barang).

![Detail transaksi](../screenshots/15-detail-transaksi.png)

Void dan retur memerlukan username dan PIN supervisor, kecuali bila dinonaktifkan di pengaturan. Void mengembalikan stok ke batch asalnya, menarik poin, dan membatalkan pemakaian voucher. Retur menghitung refund secara proporsional, termasuk diskon transaksi, voucher, poin, dan pajak; barang layak jual kembali ke stok, sedangkan barang rusak dicatat sebagai barang rusak.

![Retur](../screenshots/16-retur.png)

**Kas dan tutup kasir.** Dari layar kasir, klik **Kas** untuk mencatat kas masuk (misalnya tambahan uang receh) atau kas keluar (misalnya membeli galon). Kas keluar yang diberi kategori otomatis tercatat sebagai pengeluaran. Di akhir shift, hitung uang fisik di laci, isi pada **Tutup Kasir**, dan sistem menampilkan selisih terhadap saldo sistem (modal + penjualan tunai bersih + kas masuk − kas keluar − refund tunai). Laporan tutup kasir dapat dicetak untuk ditandatangani kasir dan supervisor.

![Shift kasir](../screenshots/17-shift-kasir.png)

## 12. Pembelian barang

Alur pembelian terdiri atas: **Purchase Request (PR) → persetujuan Manajer → Purchase Order (PO) → persetujuan Manajer → Penerimaan Barang → Invoice → Pembayaran**.

Petugas pembelian membuat PR di **Pembelian → Purchase Request → Buat PR**, memilih barang dan jumlah, lalu klik **Simpan & Ajukan**. PR juga dapat dibuat langsung dari rekomendasi AI (bab 19). Manajer membuka PR tersebut lalu klik **Setujui** atau **Tolak** dengan alasan.

![Persetujuan PR](../screenshots/18-pr-persetujuan.png)

PR yang disetujui diubah menjadi PO dengan tombol **Buat PO per Supplier**; barang dari supplier berbeda otomatis dipisah menjadi PO berbeda. PO juga dapat dibuat langsung di **Purchase Order → Buat PO**. Periksa harga, lalu **Ajukan Persetujuan**. Manajer menyetujui PO; pembuat PO tidak dapat menyetujui PO-nya sendiri, sebagai bentuk pemisahan tugas. PO yang disetujui dapat dicetak dan dikirim ke supplier.

![Persetujuan PO](../screenshots/19-po-persetujuan.png)

Utang supplier tercatat otomatis saat barang diterima. Menu **Invoice & Pembayaran** menampilkan total utang, tagihan yang lewat jatuh tempo, dan formulir pembayaran (transfer, tunai, giro), yang dapat dibayar sebagian maupun lunas. Barang rusak atau salah kirim dikembalikan lewat **Retur Supplier**, dan nilainya dapat dipotongkan dari invoice.

![Invoice supplier](../screenshots/27-invoice-supplier.png)

## 13. Penerimaan barang

Saat barang datang, petugas gudang membuka **Penerimaan Barang**, memilih PO pada daftar "PO menunggu penerimaan", lalu klik **Terima**. Isi jumlah diterima, jumlah ditolak, nomor batch, dan tanggal kedaluwarsa (wajib untuk produk FEFO), serta nomor surat jalan dan invoice supplier. Kolom **Cocok?** langsung menunjukkan apakah jumlah sesuai, kurang, atau lebih dari PO. Penerimaan boleh bertahap; PO berstatus "Diterima Sebagian" sampai semua barang lengkap, dan penerimaan melebihi sisa PO ditolak sistem.

![Penerimaan barang](../screenshots/20-penerimaan-barang.png)

Saat penerimaan disimpan, stok bertambah sebagai batch baru, harga beli dan HPP rata-rata tertimbang diperbarui, dan invoice beserta utang supplier dibuat otomatis.

## 14. Manajemen stok

**Stok & Kartu Stok** menampilkan stok per lokasi (area penjualan dan gudang), stok minimum dan maksimum, serta nilai persediaan. Status warna menandai stok habis (merah), hampir habis (kuning), dan berlebih (biru).

![Stok](../screenshots/21-stok.png)

**Kartu stok** setiap produk mencatat seluruh pergerakan (waktu, jenis, nomor referensi, lokasi, batch, masuk, keluar, saldo berjalan, dan pengguna) dan dapat difilter per periode dan lokasi, diekspor ke Excel, atau dicetak.

![Kartu stok](../screenshots/22-kartu-stok.png)

**Batch & Kedaluwarsa** menampilkan seluruh batch berstok menurut urutan FEFO. Batch yang sudah kedaluwarsa ditandai merah dan yang kedaluwarsa dalam 30 hari ditandai kuning, masing-masing dengan tombol **Keluarkan**.

![Batch & kedaluwarsa](../screenshots/23-batch-kedaluwarsa.png)

**Stok Masuk/Keluar** dipakai untuk perubahan di luar penjualan dan pembelian: stok masuk lain-lain, stok keluar (pemakaian internal), penyesuaian (+/−), barang rusak, dan barang kedaluwarsa. Untuk barang keluar, Anda dapat memilih batch tertentu atau membiarkan sistem memilih dengan FEFO. Setiap perubahan wajib memiliki alasan dan tercatat di kartu stok serta audit log.

![Barang rusak](../screenshots/24-barang-rusak.png)

**Transfer Stok** memindahkan barang antarlokasi, misalnya dari gudang ke rak display, dengan mempertahankan nomor batch dan tanggal kedaluwarsa. Penjualan kasir selalu memotong stok di lokasi yang ditandai sebagai **lokasi kasir** (**Sistem → Lokasi/Gudang**).

![Transfer stok](../screenshots/26-transfer.png)

## 15. Stock opname

Buka **Persediaan → Stock Opname**, pilih lokasi (dan bila perlu kategori, untuk opname bertahap per lorong), lalu klik **Buat Lembar Hitung**. Cetak lembar hitung, yang diurutkan per lokasi rak, untuk petugas. Isi jumlah fisik di layar; kolom pencarian dapat diisi dengan scan barcode untuk langsung menuju produk tertentu. Simpan secara bertahap, karena beberapa petugas dapat mengisi halaman yang berbeda. Selisih tampil langsung, dan filter **Ada selisih** membantu pengecekan ulang. Klik **Selesaikan & Sesuaikan Stok** untuk membukukan selisih ke kartu stok. Penjualan yang terjadi setelah lembar dibuat otomatis diperhitungkan, tetapi hitung fisik sebaiknya tetap dilakukan segera setelah lembar dibuat atau di luar jam operasional. Produk yang tidak diisi jumlah fisiknya tidak diubah.

## 16. Penggunaan AI

Pastikan layanan AI menyala (`run-ai.bat`). Buka **Kecerdasan Buatan → Dashboard AI**. Bagian atas halaman menunjukkan status layanan AI, ketersediaan TensorFlow dan XGBoost, serta waktu prediksi terakhir. Ada empat tombol utama. **Train Model** melatih model untuk produk yang belum memiliki model; bila semua produk sudah terlatih, seluruh produk dilatih. **Retrain Model** melatih ulang semua produk dengan data terbaru. **Generate Prediction** memperbarui prediksi memakai model yang sudah terlatih dan berjalan jauh lebih cepat. **Compare Models** mengevaluasi ulang semua model tanpa mengubah model terpilih. **Export Prediction** mengunduh hasil prediksi ke Excel. Semua proses berjalan di latar belakang dan kemajuannya tampil di layar. Prediksi juga diperbarui otomatis setiap malam bila penjadwal berjalan.

![Dashboard AI](../screenshots/32-dashboard-ai.png)

Kartu-kartu di dashboard menunjukkan produk yang berisiko kehabisan, perlu dipesan, overstock, fast moving, slow moving, memiliki tren meningkat, akurasi model, serta prediksi nilai penjualan 30 hari ke depan. Grafik utama membandingkan penjualan aktual 60 hari terakhir dengan prediksi 30 hari ke depan beserta pita ketidakpastiannya.

## 17. Training LSTM

LSTM (*Long Short-Term Memory*) adalah jaringan saraf untuk data berurutan dan merupakan salah satu dari lima model yang dibandingkan. Anda tidak perlu melatih LSTM secara terpisah: tombol **Train/Retrain Model** otomatis melatih LSTM untuk produk yang datanya mencukupi (bawaan minimal 120 hari riwayat, cukup sering terjual) dan membandingkannya dengan Moving Average, Exponential Smoothing, Random Forest, dan XGBoost. Untuk produk dengan data sedikit, LSTM sengaja tidak dipakai karena hasilnya tidak dapat diandalkan. LSTM adalah model yang paling lama dilatih. Pada data demo 70 produk, seluruh pelatihan memakan sekitar 10–15 menit, sehingga sebaiknya jalankan **Retrain** di luar jam ramai, misalnya seminggu sekali. Ambang data dan panjang periode uji dapat diatur di **Pengaturan → Parameter AI**. Detail arsitekturnya dijelaskan di [Dokumentasi AI](05-dokumentasi-ai.md).

## 18. Membaca hasil prediksi

Klik nama produk di halaman AI untuk membuka detail prediksinya.

![Prediksi per produk](../screenshots/34-prediksi-produk.png)

Grafik menampilkan tiga hal: garis abu-abu adalah penjualan aktual 90 hari terakhir, garis jingga putus-putus adalah prediksi model pada periode uji (data yang disembunyikan saat pelatihan, sehingga terlihat seberapa dekat model menebak), dan garis hijau adalah prediksi 30 hari ke depan dengan area interval sekitar 80%. Kotak ringkasan menampilkan prediksi 7, 14, dan 30 hari, reorder point dan safety stock, rekomendasi jumlah pesan, serta akurasi model.

Akurasi dinyatakan dengan **MAE** (rata-rata selisih absolut per hari dalam satuan barang; MAE 2 berarti tebakan rata-rata meleset 2 unit per hari), **RMSE** (seperti MAE tetapi menghukum kesalahan besar lebih berat), dan **MAPE** (persentase kesalahan, hanya dihitung pada hari yang ada penjualannya). Semakin kecil nilainya, semakin baik. Tabel riwayat evaluasi menampilkan kelima model; baris hijau adalah model terpilih. Bagian **Prediksi vs penjualan aktual** membandingkan prediksi hari-hari sebelumnya dengan penjualan yang benar-benar terjadi, sehingga akurasi di lapangan dapat dipantau. Halaman **Perbandingan Model** merangkum performa setiap model untuk seluruh produk.

![Perbandingan model](../screenshots/35-perbandingan-model.png)

Produk berlabel **data terbatas** atau **data kurang** memakai model sederhana karena riwayatnya pendek. Produk yang belum pernah terjual tidak diprediksi sama sekali; sistem tidak menampilkan angka rekaan.

## 19. Rekomendasi pembelian

Buka **Kecerdasan Buatan → Rekomendasi Pembelian**. Setiap baris menunjukkan prediksi kebutuhan, stok, barang dalam perjalanan (PO disetujui yang belum diterima), lead time, safety stock, reorder point, perkiraan berapa hari stok mencukupi, dan jumlah yang disarankan untuk dipesan. Klik ikon ⓘ untuk membaca penjelasan perhitungannya. Gunakan filter untuk menampilkan hanya produk yang perlu dipesan, berisiko kehabisan, overstock, atau dari supplier tertentu.

![Rekomendasi pembelian](../screenshots/33-rekomendasi-ai.png)

Centang produk yang akan dipesan, sesuaikan jumlahnya bila perlu, lalu klik **Buat Purchase Request dari yang dipilih**. Sistem membuat PR draft bersumber AI yang menyimpan jumlah rekomendasi AI dan jumlah keputusan Anda. **AI tidak pernah membeli secara otomatis**: PR tetap harus diajukan dan disetujui manajer, kemudian PO-nya pun kembali harus disetujui.

## 20. Laporan

Menu **Laporan** berisi laporan Penjualan (harian, mingguan, bulanan, tahunan, per produk, per kategori, per kasir, per metode pembayaran), Keuangan (laba rugi berisi pendapatan, HPP, laba kotor, diskon, pajak, dan pengeluaran; ringkasan arus kas; pengeluaran), Persediaan (stok saat ini, nilai persediaan, di bawah minimum, kosong, berlebih, kedaluwarsa, rusak, fast moving, slow moving), AI (prediksi permintaan, kebutuhan stok, akurasi, perbandingan model, rekomendasi pembelian), dan Efektivitas Promosi (potongan yang diberikan, omzet, laba, serta kenaikan penjualan dibanding 28 hari sebelum promo).

![Laporan penjualan](../screenshots/36-laporan-penjualan.png)

Semua laporan memiliki filter tanggal (beserta pintasan seperti hari ini, bulan ini, dan 12 bulan), kategori, dan produk, serta tombol **PDF**, **Excel**, dan **Print**. Hasil ekspor memuat logo dan identitas swalayan, periode, nama pencetak, dan baris total. Pengeluaran operasional seperti listrik, gaji, dan sewa dicatat di **Laporan → Pengeluaran** agar laba operasional akurat.

![Laporan keuangan](../screenshots/37-laporan-keuangan.png)

## 21. Backup dan restore

Buka **Sistem → Backup & Restore** (Super Admin). Klik **Buat Backup Sekarang** untuk backup manual. Backup otomatis diatur di **Pengaturan → Backup Otomatis** (harian atau dua kali sehari, jam, dan jumlah backup yang disimpan) dan berjalan selama `jalankan-scheduler.bat` aktif. Berkas `.sql.gz` disimpan di `storage\app\backups`; untuk menyimpannya di hard disk eksternal, isi `BACKUP_PATH` di `.env`. Unduh backup secara rutin dan simpan di media terpisah.

![Backup](../screenshots/41-backup.png)

Restore dilakukan dari daftar backup (ikon ↺) atau dengan mengunggah berkas. Anda harus mengetik **RESTORE** sebagai konfirmasi. Sebelum memulihkan, sistem otomatis membuat backup pengaman (jenis *pre-restore*), sehingga restore yang keliru masih dapat dibatalkan dengan me-restore backup pengaman tersebut.

## 22. Troubleshooting

| Masalah | Penyelesaian |
|---|---|
| Tidak bisa login, "Terlalu banyak percobaan" | Tunggu 15 menit atau minta Super Admin memeriksa akun di menu Pengguna. |
| "Kas belum dibuka" saat bayar | Buka kasir terlebih dahulu (layar Kasir akan menampilkan formulir Buka Kasir). |
| "Stok … tidak mencukupi" | Stok sistem kurang. Periksa kartu stok, lakukan penerimaan, transfer dari gudang, atau penyesuaian/opname. |
| Void ditolak "shift sudah ditutup" | Transaksi dari shift yang sudah ditutup diproses lewat menu Retur/Refund. |
| Otorisasi ditolak | Username/PIN supervisor salah atau peran tersebut tidak memiliki hak "Memberi otorisasi". PIN diatur di menu Profil. |
| Struk tidak keluar | Pastikan printer thermal adalah printer default, kertas 58/80 mm sesuai pengaturan Struk, dan pop-up/print tidak diblokir browser. |
| Dashboard AI "Layanan AI tidak aktif" | Jalankan `installation\run-ai.bat`. Bila tetap gagal, periksa `AI_SERVICE_TOKEN` di `.env` dan restart layanan AI. |
| Proses AI "Masih ada proses AI yang berjalan" | Tunggu sampai selesai. Bila layanan AI sempat dimatikan di tengah proses, job dianggap kedaluwarsa setelah 3 jam atau dapat dijalankan ulang setelah layanan dinyalakan kembali. |
| Laporan PDF lambat/terpotong | Persempit periode atau filter; laporan dengan banyak kolom otomatis memakai orientasi *landscape*. |
| Komputer kasir lain tidak bisa membuka aplikasi | Periksa IP server, firewall port 80 (Private), dan `APP_URL` (lihat Panduan LAN). |
| Halaman error 500 | Lihat `storage\logs\laravel.log`. Pastikan Apache/MySQL berjalan dan ekstensi PHP aktif. |
| Data perlu dikembalikan | Gunakan Backup & Restore. Restore selalu membuat backup pengaman terlebih dahulu. |
