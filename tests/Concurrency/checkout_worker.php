<?php
/**
 * Proses pekerja untuk uji konkurensi: menjalankan satu checkout kasir di proses PHP terpisah.
 * Argumen: user_id product_id qty client_uuid
 */
putenv('APP_ENV=testing');
putenv('DB_DATABASE=smartmart_test');
$_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = 'smartmart_test';
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[, $userId, $productId, $qty, $uuid] = $argv;
usleep(random_int(0, 30000));
try {
    $user = App\Models\User::findOrFail((int) $userId);
    auth()->setUser($user);
    $sale = app(App\Services\SaleService::class)->checkout([
        'client_uuid' => $uuid,
        'items' => [['product_id' => (int) $productId, 'qty' => (float) $qty]],
        'payments' => [['method' => 'cash', 'amount' => 1000000]],
    ], $user);
    echo json_encode(['ok' => true, 'sale' => $sale->id, 'invoice' => $sale->invoice_no]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
