# Dokumentasi AI — Prediksi Permintaan & Kebutuhan Stok

Dokumen ini menjelaskan cara kerja modul kecerdasan buatan SMARTMART AI POS secara utuh: data apa yang dipakai, bagaimana data dibersihkan, model apa saja yang dibandingkan, bagaimana model dievaluasi tanpa kebocoran data, bagaimana hasil prediksi diubah menjadi rekomendasi pembelian, serta batasan-batasan yang perlu dipahami pengguna. Bagian akhir memuat referensi ilmiah yang menjadi dasar setiap keputusan metodologis.

## 1. Arsitektur

Modul AI berjalan sebagai layanan Python terpisah (`ai-service/`) yang dibangun dengan FastAPI dan hanya mendengarkan alamat `127.0.0.1:8001`, sehingga tidak dapat diakses langsung dari komputer lain di jaringan. Aplikasi Laravel berperan sebagai satu-satunya klien: ketika pengguna menekan tombol **Train Model**, **Retrain Model**, **Generate Prediction**, atau **Compare Models**, Laravel membuat baris di tabel `ai_jobs`, lalu memanggil `POST /jobs` dengan header `X-AI-Token`. Layanan AI menjalankan pekerjaan di latar belakang, membaca data langsung dari database MySQL yang sama, dan menuliskan hasilnya ke tabel `ai_model_runs`, `ai_forecasts`, dan `ai_recommendations`. Dashboard Laravel membaca tabel-tabel tersebut dan memantau kemajuan job setiap tiga detik. Seluruh proses berjalan lokal tanpa layanan cloud maupun API berbayar.

Pembagian peran ini disengaja. Operasional kasir tidak pernah bergantung pada layanan AI: bila layanan AI mati, kasir, stok, dan laporan tetap berjalan normal, dan dashboard AI menampilkan pesan jujur bahwa layanan tidak aktif alih-alih menampilkan angka rekaan.

## 2. Pipeline

Pipeline mengikuti sebelas tahap yang diminta spesifikasi, dan masing-masing dapat ditelusuri ke kode sumber.

**Pengumpulan data** (`app/data.py`) mengambil penjualan harian bersih retur per produk dari `sale_items` dan `sales` dengan mengecualikan transaksi void, perubahan stok harian dari kartu stok (`stock_movements`), kalender hari libur dari tabel `holidays`, jadwal promosi dari `promotions` beserta `promotion_items`, serta jumlah barang yang sudah dipesan tetapi belum diterima dari PO berstatus disetujui atau diterima sebagian.

**Praproses dan penanganan nilai hilang.** Data penjualan diubah menjadi deret harian yang kontinu. Hari tanpa transaksi bukan data hilang melainkan penjualan nol, sehingga diisi 0. Harga jual harian dihitung dari rata-rata harga transaksi dan diisi maju (*forward fill*) pada hari tanpa penjualan. Langkah terpenting adalah **koreksi permintaan tersensor**: bila stok awal suatu hari bernilai nol atau kurang, penjualan nol pada hari itu tidak mencerminkan permintaan, melainkan ketiadaan barang. Hari-hari seperti ini ditandai `in_stock = 0`, dan nilai permintaannya diimputasi dengan median bergulir tujuh hari dari hari-hari yang stoknya tersedia (`qty_clean`). Model dilatih pada `qty_clean` agar tidak belajar bahwa permintaan turun setiap kali toko kehabisan stok. Dengan cara inilah data ketersediaan stok dimanfaatkan.

**Fitur** (`app/features.py`) terdiri atas hari dalam minggu, tanggal dalam bulan, bulan, penanda periode gajian (tanggal 25 sampai 3), hari libur, sehari sebelum libur, penanda promosi, dan rasio harga terhadap median harga historis. Model pohon (Random Forest dan XGBoost) juga memakai lag 1, 2, 3, 7, 14, dan 28 hari serta rata-rata dan simpangan baku bergulir. LSTM menerima jendela 28 hari berisi permintaan hari sebelumnya yang sudah dinormalisasi, representasi sinus–kosinus hari dan bulan, serta variabel eksogen yang sama.

**Normalisasi** dilakukan di dalam model. Pada LSTM, faktor skala diambil dari persentil ke-99 data latih dikali 1,2. Faktor ini dihitung hanya dari data latih lipatan yang sedang dievaluasi sehingga tidak ada informasi masa depan yang bocor ke proses pelatihan. Pengujian otomatis `test_lstm_is_reproducible_and_scaler_uses_train_only` memverifikasi hal ini.

**Pembentukan sequence** untuk LSTM menghasilkan pasangan (jendela 28 hari → permintaan hari berikutnya). Model pohon memakai matriks supervised yang setiap barisnya hanya berisi informasi sampai hari sebelum target (`ml_matrix`). Pengujian `test_ml_features_use_only_past_values` memastikan bahwa mengubah nilai masa depan tidak mengubah fitur hari ini.

**Pembagian data latih dan uji berdasarkan waktu** memakai validasi *rolling origin* (Tashman, 2000; Bergmeir & Benítez, 2012). Dengan pengaturan bawaan, dua lipatan uji masing-masing 14 hari diambil dari bagian paling akhir data, misalnya uji pertama pada hari ke-339–352 dengan latih hari 1–338, dan uji kedua pada hari ke-353–366 dengan latih hari 1–352. Data latih selalu mendahului data uji, tidak ada pengacakan urutan waktu, dan prediksi periode uji dibuat secara **rekursif multi-langkah**: model tidak pernah melihat nilai aktual periode uji selama memprediksi periode tersebut. Ini meniru kondisi nyata ketika toko meminta prediksi 14 hari ke depan.

**Pelatihan, evaluasi, dan pemilihan model.** Setiap kandidat dilatih dan diuji pada kedua lipatan. Model dengan MAE rata-rata terkecil dipilih untuk produk tersebut. Bila nilainya seri, model yang lebih sederhana diutamakan. Model terpilih kemudian dilatih ulang pada seluruh data dan disimpan.

**Penyimpanan model** berada di `ai-service/models/<id_produk>/`. Model scikit-learn dan statsmodels disimpan dengan joblib, sedangkan LSTM disimpan dalam format `.keras` beserta berkas `.json` berisi faktor skala dan hiperparameter.

**Prediksi otomatis** menghasilkan prediksi harian 30 hari ke depan dengan interval ±80% (prediksi ± 1,2816 × RMSE validasi). Prediksi 7, 14, dan 30 hari serta prediksi nilai penjualan bulanan diturunkan dari deret ini. Penjadwal Laravel (`ai:predict`) memperbarui prediksi setiap malam pukul 23.30 bila layanan AI menyala. Mode *Generate Prediction* tidak melatih ulang model berat: model pohon dan LSTM yang tersimpan dimuat lalu diberi riwayat terbaru, sedangkan model ringan (Moving Average dan Exponential Smoothing) di-*fit* ulang karena biayanya sangat kecil.

**Visualisasi** tersedia dalam dua bentuk: grafik interaktif Chart.js di dashboard dan halaman produk, serta grafik PNG Matplotlib dari endpoint `GET /plots/product/{id}.png` yang menampilkan penjualan aktual 90 hari, prediksi periode uji, dan prediksi 30 hari dengan pita interval.

## 3. Model yang Dibandingkan

**Moving Average** memprediksi rata-rata jendela terakhir secara datar. Lebar jendela (7, 14, atau 28 hari) dipilih otomatis dengan validasi internal pada 14 hari terakhir data latih. Model ini menjadi patokan dan sekaligus pilihan aman untuk produk dengan data sedikit.

**Exponential Smoothing** memakai metode Holt–Winters aditif dengan musiman mingguan (periode 7) dan tren teredam (Holt, 2004; Winters, 1960; Hyndman & Athanasopoulos, 2021). Bila data kurang dari 28 hari atau tidak bervariasi, model turun ke *simple exponential smoothing*.

**Random Forest** (Breiman, 2001) dengan 200 pohon, kedalaman maksimum 10, dan minimum 3 sampel per daun, dipakai secara rekursif: prediksi hari ke-*h* menjadi nilai lag untuk hari ke-*h+1*.

**XGBoost** (Chen & Guestrin, 2016) dengan 300 pohon, kedalaman 4, dan *learning rate* 0,05 memakai fitur yang sama. Bila pustaka xgboost gagal dipasang, model ini dilewati secara otomatis tanpa menghentikan pipeline.

**LSTM** (Hochreiter & Schmidhuber, 1997) terdiri atas satu lapisan LSTM 32 unit, Dropout 0,1, Dense 16 (ReLU), dan keluaran ReLU agar prediksi tidak negatif. Model dilatih dengan Adam (*learning rate* 0,005) dan fungsi rugi Huber hingga 60 epoch dengan *early stopping* (patience 8). Validasi internal memakai 15% sampel terakhir sehingga data validasi tetap berada setelah data latih menurut urutan waktu.

**LSTM tidak dipaksakan.** LSTM hanya ikut dibandingkan bila riwayat produk sedikitnya `ai_lstm_min_days` (bawaan 120 hari) ditambah periode uji, minimal 35% harinya memiliki penjualan, dan rata-rata penjualan harian sedikitnya 0,5 unit. Produk dengan riwayat di bawah `ai_min_history_days` ditambah periode uji hanya memakai Moving Average dan Exponential Smoothing (kualitas data "terbatas"). Produk dengan riwayat kurang dari 14 hari memakai Moving Average tanpa evaluasi (kualitas data "kurang"). Produk tanpa penjualan sama sekali **tidak diprediksi**: rekomendasinya hanya mengacu pada stok minimum dan diberi keterangan eksplisit. Ketentuan ini sejalan dengan temuan Makridakis dkk. (2018) bahwa metode statistik sederhana sering kali menyaingi atau mengungguli metode *machine learning* pada deret pendek.

Hasil pada data demo menunjukkan bahwa tidak ada satu model yang selalu unggul. Dari 70 produk, model terpilih tersebar ke kelima jenis model, dan pada produk yang permintaannya sangat acak, Moving Average kadang justru menang. Inilah alasan pemilihan model dilakukan per produk.

## 4. Metrik Evaluasi

Sistem menyimpan empat metrik untuk setiap model dan produk. **MAE** (*mean absolute error*) menjadi dasar pemilihan karena mudah ditafsirkan dalam satuan barang per hari. **RMSE** memberi bobot lebih pada kesalahan besar dan sekaligus dipakai sebagai estimasi galat harian (σ) untuk safety stock dan interval prediksi. **MAPE** dihitung **hanya pada hari dengan penjualan aktual lebih dari nol**, karena MAPE tidak terdefinisi ketika aktual bernilai nol dan menjadi tidak stabil ketika aktual sangat kecil (Hyndman & Koehler, 2006). Bila periode uji tidak memiliki hari dengan aktual positif, MAPE disimpan sebagai kosong, bukan nol. **sMAPE** disimpan sebagai pelengkap yang tetap terdefinisi saat aktual bernilai nol. Hari ketika stok habis tidak ikut dinilai, karena pada hari tersebut kesalahan prediksi tidak dapat diukur terhadap permintaan yang sebenarnya.

Halaman produk AI juga menampilkan **perbandingan prediksi dengan penjualan aktual**: prediksi yang dibuat pada hari-hari sebelumnya dibandingkan dengan penjualan yang benar-benar terjadi setelahnya. Angka ini menggambarkan akurasi nyata di lapangan, bukan sekadar akurasi pada data uji.

## 5. Dari Prediksi ke Rekomendasi Pembelian

Rekomendasi memakai kebijakan *periodic review order-up-to* (Silver dkk., 2017). Misalkan *L* adalah lead time (hari) yang diambil berurutan dari pengaturan produk, lalu supplier, lalu nilai bawaan aplikasi; *R* adalah periode review (bawaan 7 hari); *d̂ₜ* adalah prediksi harian; σ adalah RMSE validasi model terpilih; dan *z* adalah faktor tingkat layanan (bawaan 95%, z = 1,645). Maka:

```
Safety stock (SS)          = z · σ · √L        (dapat ditimpa manual per produk)
Reorder Point (ROP)        = Σ d̂ₜ selama L hari + SS
Posisi persediaan (IP)     = stok tersedia + barang dalam perjalanan (PO disetujui, belum diterima)
Jumlah pesan (Q)           = max(0, Σ d̂ₜ selama (L + R) hari + SS − IP)
```

Rumus ROP tersebut sama persis dengan formula dasar pada spesifikasi, yaitu permintaan rata-rata selama lead time ditambah safety stock. Nilai Q kemudian disesuaikan dengan *minimum order quantity*, dibatasi stok maksimum produk bila stok maksimum masih di atas ROP, dan dibulatkan ke atas untuk barang yang tidak boleh berjumlah pecahan. Setiap rekomendasi dilengkapi penjelasan tekstual tentang asal angkanya, sehingga petugas pembelian dapat menilainya sebelum mengajukan.

Sistem juga mengklasifikasikan setiap produk. Produk ditandai **berisiko kehabisan** bila stoknya habis atau lebih kecil daripada kebutuhan selama lead time, dan **overstock** bila stoknya melebihi kebutuhan 60 hari dan melampaui stok maksimum. Berdasarkan rata-rata penjualan 30 hari terakhir, produk dikelompokkan menjadi **fast moving** (20% tertinggi), **slow moving** (20% terendah yang masih terjual), atau **tidak laku** (tidak terjual 30 hari). **Tren** dinilai dengan membandingkan rata-rata 28 hari terakhir terhadap 28 hari sebelumnya: naik bila lebih dari +10%, turun bila kurang dari −10%.

**AI tidak pernah membeli secara otomatis.** Tombol *Buat Purchase Request* di halaman rekomendasi hanya menghasilkan PR berstatus *draft* bersumber "AI", yang menyimpan jumlah rekomendasi AI di samping jumlah yang diputuskan petugas. PR tersebut harus diajukan, disetujui manajer, dikonversi menjadi PO, lalu PO pun kembali memerlukan persetujuan. Pengujian `test_recommendation_becomes_purchase_request_never_automatic_purchase` mengunci perilaku ini.

## 6. Reproduktibilitas

Setiap baris `ai_model_runs` menyimpan jenis dan versi model, rentang data latih dan uji, jumlah observasi, hash SHA-256 dari deret yang dipakai, *random seed* (bawaan 42, diatur lewat `AI_RANDOM_SEED`), hiperparameter, versi pustaka (numpy, pandas, scikit-learn, statsmodels, TensorFlow), lokasi berkas model, serta nilai aktual dan prediksi periode uji. LSTM dilatih dengan `tf.keras.utils.set_random_seed` dan `enable_op_determinism`. Pengujian `test_lstm_is_reproducible_and_scaler_uses_train_only` memverifikasi bahwa dua kali pelatihan dengan seed dan data yang sama menghasilkan prediksi yang identik. Dengan demikian, hasil AI dapat direproduksi selama model dan datanya tercatat.

## 7. Parameter yang Dapat Diatur

Super Admin dapat mengubah parameter berikut di menu **Identitas & Pengaturan → Parameter AI**: lead time bawaan, periode review, tingkat layanan (90%, 95%, 97,5%, atau 99%), minimal hari data untuk model ML, minimal hari data untuk LSTM, dan panjang periode uji. Perubahan berlaku pada job berikutnya.

## 8. Kinerja dan Kebutuhan Perangkat

Pada komputer uji dengan dua inti CPU tanpa GPU, pelatihan penuh 70 produk dengan riwayat satu tahun memakan sekitar 14 menit. Sebagian besar waktu itu terpakai untuk LSTM, yang pada setiap produk yang memenuhi syarat dilatih tiga kali (dua lipatan evaluasi ditambah pelatihan akhir). *Generate Prediction* jauh lebih cepat karena tidak melatih ulang model berat. Waktu pelatihan bertambah kurang lebih linear terhadap jumlah produk. Untuk toko dengan ribuan SKU, disarankan menjalankan *Retrain* di luar jam operasional, misalnya seminggu sekali, dan memakai *Generate Prediction* setiap malam. Job berjalan di latar belakang, sehingga aplikasi tetap dapat dipakai selama pelatihan, dan hanya satu job yang dapat berjalan dalam satu waktu.

## 9. Keterbatasan

Prediksi bersifat statistik dan harus ditinjau manusia. Model belum memodelkan efek kanibalisasi antarproduk, perubahan harga pesaing, atau kejadian luar biasa yang tidak tercatat sebagai hari libur maupun promosi. Hari libur keagamaan yang tanggalnya bergeser setiap tahun harus diperbarui di menu **Hari Libur** agar ikut diperhitungkan. Koreksi permintaan tersensor hanya mendeteksi stok habis pada awal hari, belum stok yang habis di tengah hari. Interval prediksi mengasumsikan galat simetris dengan simpangan setara RMSE validasi, sehingga pada produk yang permintaannya sangat jarang interval ini cenderung terlalu sempit. Untuk produk baru, sistem dengan sengaja tidak membuat prediksi sampai datanya cukup.

## 10. Referensi

Bergmeir, C., & Benítez, J. M. (2012). On the use of cross-validation for time series predictor evaluation. *Information Sciences, 191*, 192–213. https://doi.org/10.1016/j.ins.2011.12.028

Breiman, L. (2001). Random forests. *Machine Learning, 45*(1), 5–32. https://doi.org/10.1023/A:1010933404324

Chen, T., & Guestrin, C. (2016). XGBoost: A scalable tree boosting system. In *Proceedings of the 22nd ACM SIGKDD International Conference on Knowledge Discovery and Data Mining* (pp. 785–794). https://doi.org/10.1145/2939672.2939785

Hochreiter, S., & Schmidhuber, J. (1997). Long short-term memory. *Neural Computation, 9*(8), 1735–1780. https://doi.org/10.1162/neco.1997.9.8.1735

Holt, C. C. (2004). Forecasting seasonals and trends by exponentially weighted moving averages. *International Journal of Forecasting, 20*(1), 5–10. https://doi.org/10.1016/j.ijforecast.2003.09.015

Hyndman, R. J., & Athanasopoulos, G. (2021). *Forecasting: Principles and practice* (3rd ed.). OTexts. https://otexts.com/fpp3/

Hyndman, R. J., & Koehler, A. B. (2006). Another look at measures of forecast accuracy. *International Journal of Forecasting, 22*(4), 679–688. https://doi.org/10.1016/j.ijforecast.2006.03.001

Makridakis, S., Spiliotis, E., & Assimakopoulos, V. (2018). Statistical and machine learning forecasting methods: Concerns and ways forward. *PLOS ONE, 13*(3), e0194889. https://doi.org/10.1371/journal.pone.0194889

Silver, E. A., Pyke, D. F., & Thomas, D. J. (2017). *Inventory and production management in supply chains* (4th ed.). CRC Press. https://doi.org/10.1201/9781315374406

Tashman, L. J. (2000). Out-of-sample tests of forecasting accuracy: An analysis and review. *International Journal of Forecasting, 16*(4), 437–450. https://doi.org/10.1016/S0169-2070(00)00065-0

Winters, P. R. (1960). Forecasting sales by exponentially weighted moving averages. *Management Science, 6*(3), 324–342. https://doi.org/10.1287/mnsc.6.3.324
