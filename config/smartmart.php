<?php

/*
 | Konfigurasi khusus SMARTMART AI POS (dibaca dari .env).
 | Selalu akses lewat config('smartmart.*') agar aman saat `php artisan config:cache`.
 */
return [
    // Paksa URL https (untuk hosting dengan SSL, mis. InfinityFree).
    'force_https' => (bool) env('FORCE_HTTPS', false),
    'ai' => [
        // Kosongkan AI_SERVICE_URL untuk mode hosting: aplikasi tidak memanggil
        // layanan AI dan hanya menampilkan prediksi yang sudah ada di database.
        'enabled' => trim((string) env('AI_SERVICE_URL', 'http://127.0.0.1:8001')) !== '',
        'url' => env('AI_SERVICE_URL', 'http://127.0.0.1:8001'),
        'token' => env('AI_SERVICE_TOKEN', ''),
        'timeout' => (int) env('AI_SERVICE_TIMEOUT', 600),
    ],
    'backup' => [
        'path' => env('BACKUP_PATH') ?: null,
        'mysqldump' => env('MYSQLDUMP_PATH') ?: null,
        'mysql' => env('MYSQL_PATH') ?: null,
        // auto = mysqldump bila tersedia, selain itu dumper PHP; php = selalu dumper PHP.
        'method' => env('BACKUP_METHOD', 'auto'),
    ],
];
