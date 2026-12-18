# Pemakaian di Jaringan Lokal (LAN) & Banyak Kasir

SMARTMART AI POS dirancang *local-first*. Satu komputer berperan sebagai **server** yang menjalankan XAMPP (Apache dan MySQL) serta layanan AI, sedangkan komputer kasir lain, tablet, atau ponsel cukup membuka aplikasi lewat browser di jaringan lokal toko. Semua data tersimpan di server, sehingga ketika internet mati transaksi tetap berjalan selama jaringan lokal (router/switch) menyala.

## 1. Beri server IP tetap

Agar alamat aplikasi tidak berubah-ubah, atur IP statis pada komputer server, misalnya `192.168.1.10`, lewat **Settings → Network & Internet → Ethernet/Wi-Fi → Edit IP assignment → Manual**. Cara lain adalah membuat reservasi DHCP di router toko. Periksa IP server dengan perintah `ipconfig` di Command Prompt.

## 2. Konfigurasi Apache

Pada konfigurasi bawaan XAMPP, folder `htdocs` sudah dapat diakses dari jaringan lokal, sehingga komputer kasir bisa langsung membuka `http://192.168.1.10/smartmart-ai-pos/`. Ubah juga `APP_URL` di `.env` menjadi alamat tersebut, lalu jalankan `php artisan optimize:clear`.

Untuk alamat yang lebih rapi (`http://192.168.1.10/`) sekaligus pembatasan akses hanya dari subnet toko, salin isi `installation/apache-lan.conf` ke `C:\xampp\apache\conf\extra\httpd-vhosts.conf`. Sesuaikan subnet pada baris `Require ip` dengan jaringan Anda, ubah `APP_URL` menjadi `http://192.168.1.10`, lalu restart Apache. Konfigurasi ini mengarahkan *DocumentRoot* langsung ke folder `public`, sehingga berkas kode dan `.env` berada di luar jangkauan web.

Halaman phpMyAdmin di XAMPP secara bawaan hanya dapat dibuka dari server itu sendiri (`Require local` di `httpd-xampp.conf`). Biarkan tetap demikian.

## 3. Konfigurasi Windows Firewall

Izinkan Apache menerima koneksi dari jaringan privat: buka **Windows Defender Firewall → Advanced settings → Inbound Rules → New Rule → Port → TCP 80 → Allow → Private** saja (jangan *Public*). Bila Windows menampilkan dialog "Allow Apache HTTP Server" saat Apache pertama kali dijalankan, centang hanya **Private networks**.

**Jangan** membuka port 3306 (MySQL) maupun 8001 (layanan AI). Kedua layanan itu hanya dipakai oleh aplikasi di komputer server sendiri, sehingga komputer kasir tidak pernah perlu terhubung langsung ke database.

## 4. Konfigurasi database

Biarkan MySQL/MariaDB mendengarkan `127.0.0.1` saja, sesuai bawaan XAMPP (`bind-address` di `C:\xampp\mysql\bin\my.ini`). Beri kata sandi pada `root` atau buat pengguna khusus dengan hak terbatas pada database `smartmart`, lalu isi kredensialnya di `.env`:

```sql
CREATE USER 'smartmart'@'localhost' IDENTIFIED BY 'kata-sandi-kuat';
GRANT ALL PRIVILEGES ON smartmart.* TO 'smartmart'@'localhost';
FLUSH PRIVILEGES;
```

Tabel memakai mesin InnoDB, sehingga transaksi dan penguncian baris (*row locking*) bekerja dengan benar untuk banyak kasir.

## 5. Banyak kasir bersamaan — bagaimana konsistensi dijaga

Setiap kasir login dengan akunnya sendiri dan membuka shift kas sendiri. Saat transaksi disimpan, seluruh langkahnya (nomor invoice, pemotongan stok per batch dengan FEFO, pembayaran, poin member, voucher, dan kartu stok) dijalankan dalam **satu transaksi database**.

Baris produk dikunci dengan `SELECT … FOR UPDATE`. Bila dua kasir menjual produk yang sama pada saat bersamaan, keduanya diproses berurutan, sehingga stok tidak pernah terjual melebihi persediaan. Produk dalam keranjang selalu dikunci dengan urutan yang sama (berdasarkan id) untuk mencegah *deadlock*.

Nomor dokumen dibuat dengan pernyataan atomik `INSERT … ON DUPLICATE KEY UPDATE … LAST_INSERT_ID()`, sehingga tidak ada nomor ganda dan tidak ada *deadlock* antar kasir.

Setiap keranjang membawa `client_uuid` unik. Bila tombol bayar tertekan dua kali atau jaringan putus lalu kasir mengirim ulang, server mengembalikan transaksi yang sama dan tidak memotong stok dua kali.

Perilaku ini diuji dengan delapan proses PHP terpisah yang serentak berebut lima unit stok terakhir (`tests/Feature/ConcurrencyTest.php`). Hasilnya selalu tepat lima transaksi berhasil, stok akhir nol, dan nomor invoice tidak ada yang ganda.

## 6. Perangkat kasir

Scanner barcode USB bekerja sebagai keyboard: arahkan kursor ke kolom scan (tombol **F2**), scan, dan produk langsung masuk keranjang. Printer thermal 58 mm atau 80 mm dipasang di komputer kasir masing-masing sebagai printer bawaan Windows, karena struk dicetak oleh browser di komputer kasir tersebut. Tablet dan ponsel dapat dipakai untuk melihat dashboard, stok, dan laporan, maupun untuk stock opname keliling.
