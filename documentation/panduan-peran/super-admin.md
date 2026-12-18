# Panduan Super Admin

Super Admin memegang seluruh konfigurasi aplikasi dan bertanggung jawab atas keamanan data. Peran ini sebaiknya hanya dimiliki satu atau dua orang (pemilik atau penanggung jawab TI), dan akunnya tidak dipakai untuk transaksi harian.

## Hari pertama

Login sebagai `superadmin`, lalu ganti kata sandi dan PIN lewat menu profil di pojok kanan atas. Buka **Sistem → Identitas & Pengaturan** dan isi nama aplikasi, nama swalayan, cabang, alamat, telepon, email, NPWP, logo, dan favicon ([Panduan §6](../06-panduan-pengguna.md#6-pengaturan-nama-dan-logo-swalayan)). Periksa tab **Pajak & Format** (aktif/tidaknya PPN, tarif, harga termasuk pajak atau belum), tab **Struk** (lebar 58/80 mm dan footer), serta tab **Kasir & Loyalitas** (nilai poin, batas diskon kasir, kewajiban otorisasi void/retur, batas percobaan login). Atur **Backup Otomatis** dan isi `BACKUP_PATH` di `.env` bila backup ingin disimpan di hard disk eksternal. Periksa **Lokasi/Gudang** dan pastikan lokasi kasir sudah benar. Terakhir, buat akun untuk setiap pegawai di **Pengguna**, berikan PIN otorisasi hanya kepada supervisor, lalu nonaktifkan akun demo yang tidak dipakai.

![Identitas](../../screenshots/03-identitas.png)

## Hak akses

Di **Sistem → Hak Akses**, sesuaikan hak setiap peran dengan pembagian tugas di toko Anda, atau buat peran baru (misalnya "Kepala Kasir"). Pertahankan pemisahan tugas: orang yang membuat PO sebaiknya bukan orang yang menyetujuinya. Sistem pun menolak pembuat PO menyetujui PO-nya sendiri. Hak `pos.authorize` berarti seseorang boleh menyetujui void, retur, dan diskon besar dengan PIN-nya, sehingga berikan dengan hati-hati. Hak `ai.config` memungkinkan pengguna mengatur parameter AI tanpa akses ke pengaturan lain.

![Hak akses](../../screenshots/05-hak-akses.png)

## Rutin

Setiap minggu, tinjau **Audit Log**. Saring berdasarkan aksi `void`, `price_change`, `permission_change`, `login_failed`, `authorization_failed`, atau `restore` untuk melihat aktivitas yang tidak wajar. Pastikan backup terjadwal berhasil di **Backup & Restore**, lalu unduh salah satu backup ke media terpisah. Setiap bulan, uji restore di komputer lain bila memungkinkan, perbarui kalender **Hari Libur** (libur keagamaan yang tanggalnya bergeser setiap tahun) agar prediksi AI akurat, dan atur **Parameter AI** bila diperlukan.

![Audit log](../../screenshots/40-audit-log.png)

## Hal yang hanya dapat dilakukan Super Admin

Hal-hal berikut hanya dapat dilakukan Super Admin: mengubah identitas dan pengaturan aplikasi, mengatur hak akses, mengelola akun Super Admin lain, melihat audit log, serta melakukan backup dan restore. Super Admin juga dapat mengakses seluruh menu lain sebagai cadangan bila petugas berhalangan.
