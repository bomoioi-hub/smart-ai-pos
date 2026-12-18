<?php

/*
 | Konfigurasi khusus SMARTMART AI POS (dibaca dari .env).
 | Selalu akses lewat config('smartmart.*') agar aman saat `php artisan config:cache`.
 */
return [
    'ai' => [
        'url' => env('AI_SERVICE_URL', 'http://127.0.0.1:8001'),
        'token' => env('AI_SERVICE_TOKEN', ''),
        'timeout' => (int) env('AI_SERVICE_TIMEOUT', 600),
    ],
    'backup' => [
        'path' => env('BACKUP_PATH') ?: null,
        'mysqldump' => env('MYSQLDUMP_PATH') ?: null,
        'mysql' => env('MYSQL_PATH') ?: null,
    ],
];
