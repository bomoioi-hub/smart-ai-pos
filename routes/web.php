<?php

use App\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

Route::middleware('guest')->group(function () {
    Route::get('login', [C\AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [C\AuthController::class, 'login'])->name('login.attempt');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('logout', [C\AuthController::class, 'logout'])->name('logout');
    Route::get('profile', [C\ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [C\ProfileController::class, 'update'])->name('profile.update');

    Route::get('dashboard', [C\DashboardController::class, 'index'])->name('dashboard')->middleware('perm:dashboard.view');
    Route::get('dashboard/charts', [C\DashboardController::class, 'charts'])->name('dashboard.charts')->middleware('perm:dashboard.view');
    Route::get('notifications', [C\DashboardController::class, 'notifications'])->name('notifications');

    // ===== POS / Kasir =====
    Route::prefix('pos')->name('pos.')->group(function () {
        Route::middleware('perm:pos.access')->group(function () {
            Route::get('/', [C\PosController::class, 'index'])->name('index');
            Route::get('search', [C\PosController::class, 'search'])->name('search');
            Route::get('scan', [C\PosController::class, 'scan'])->name('scan');
            Route::get('customers', [C\PosController::class, 'customers'])->name('customers');
            Route::post('calculate', [C\PosController::class, 'calculate'])->name('calculate');
            Route::post('checkout', [C\PosController::class, 'checkout'])->name('checkout');
            Route::get('held', [C\PosController::class, 'held'])->name('held');
            Route::post('hold', [C\PosController::class, 'hold'])->name('hold');
            Route::post('held/{held}/resume', [C\PosController::class, 'resume'])->name('resume');
            Route::delete('held/{held}', [C\PosController::class, 'discardHeld'])->name('held.destroy');
        });
        Route::get('receipt/{sale}', [C\PosController::class, 'receipt'])->name('receipt');
    });

    Route::prefix('shifts')->name('shifts.')->group(function () {
        Route::get('/', [C\ShiftController::class, 'index'])->name('index');
        Route::get('current', [C\ShiftController::class, 'current'])->name('current')->middleware('perm:shift.manage');
        Route::post('open', [C\ShiftController::class, 'open'])->name('open')->middleware('perm:shift.manage');
        Route::post('{shift}/movement', [C\ShiftController::class, 'movement'])->name('movement')->middleware('perm:shift.manage');
        Route::post('{shift}/close', [C\ShiftController::class, 'close'])->name('close')->middleware('perm:shift.manage');
        Route::get('{shift}', [C\ShiftController::class, 'show'])->name('show');
        Route::get('{shift}/print', [C\ShiftController::class, 'print'])->name('print');
    });

    Route::prefix('sales')->name('sales.')->group(function () {
        Route::get('/', [C\SaleController::class, 'index'])->name('index');
        Route::get('{sale}', [C\SaleController::class, 'show'])->name('show');
        Route::post('{sale}/void', [C\SaleController::class, 'void'])->name('void')->middleware('perm:pos.void');
        Route::get('{sale}/return', [C\SaleController::class, 'returnForm'])->name('return')->middleware('perm:pos.refund');
        Route::post('{sale}/return', [C\SaleController::class, 'processReturn'])->name('return.store')->middleware('perm:pos.refund');
        Route::post('{sale}/reprint', [C\SaleController::class, 'reprint'])->name('reprint')->middleware('perm:pos.reprint');
    });

    // ===== Master data =====
    Route::middleware('perm:products.view')->group(function () {
        Route::get('products', [C\ProductController::class, 'index'])->name('products.index');
        Route::get('products/data', [C\ProductController::class, 'data'])->name('products.data');
    });
    Route::middleware('perm:products.import')->group(function () {
        Route::get('products/export', [C\ProductController::class, 'export'])->name('products.export');
        Route::get('products/import/template', [C\ProductController::class, 'importTemplate'])->name('products.import.template');
        Route::post('products/import', [C\ProductController::class, 'import'])->name('products.import');
    });
    Route::middleware('perm:products.barcode')->group(function () {
        Route::get('products/barcodes', [C\ProductController::class, 'barcodeForm'])->name('products.barcodes');
        Route::post('products/barcodes/print', [C\ProductController::class, 'barcodePrint'])->name('products.barcodes.print');
        Route::get('products/{product}/barcode.svg', [C\ProductController::class, 'barcodeSvg'])->name('products.barcode.svg');
    });
    Route::middleware('perm:products.manage')->group(function () {
        Route::get('products/create', [C\ProductController::class, 'create'])->name('products.create');
        Route::post('products', [C\ProductController::class, 'store'])->name('products.store');
        Route::get('products/{product}/edit', [C\ProductController::class, 'edit'])->name('products.edit');
        Route::put('products/{product}', [C\ProductController::class, 'update'])->name('products.update');
        Route::delete('products/{product}', [C\ProductController::class, 'destroy'])->name('products.destroy');
        Route::get('products/generate-barcode', [C\ProductController::class, 'generateBarcode'])->name('products.generate-barcode');
    });
    Route::get('products/{product}', [C\ProductController::class, 'show'])->name('products.show')->middleware('perm:products.view');

    Route::middleware('perm:categories.manage')->group(function () {
        Route::resource('categories', C\CategoryController::class)->except(['show', 'create', 'edit']);
        Route::resource('brands', C\BrandController::class)->except(['show', 'create', 'edit']);
        Route::resource('units', C\UnitController::class)->except(['show', 'create', 'edit']);
    });
    Route::get('suppliers', [C\SupplierController::class, 'index'])->name('suppliers.index')->middleware('perm:suppliers.view');
    Route::middleware('perm:suppliers.manage')->group(function () {
        Route::post('suppliers', [C\SupplierController::class, 'store'])->name('suppliers.store');
        Route::put('suppliers/{supplier}', [C\SupplierController::class, 'update'])->name('suppliers.update');
        Route::delete('suppliers/{supplier}', [C\SupplierController::class, 'destroy'])->name('suppliers.destroy');
    });
    Route::get('suppliers/{supplier}', [C\SupplierController::class, 'show'])->name('suppliers.show')->middleware('perm:suppliers.view');

    Route::get('customers', [C\CustomerController::class, 'index'])->name('customers.index')->middleware('perm:customers.view');
    Route::middleware('perm:customers.manage')->group(function () {
        Route::post('customers', [C\CustomerController::class, 'store'])->name('customers.store');
        Route::put('customers/{customer}', [C\CustomerController::class, 'update'])->name('customers.update');
        Route::delete('customers/{customer}', [C\CustomerController::class, 'destroy'])->name('customers.destroy');
        Route::post('customers/{customer}/points', [C\CustomerController::class, 'adjustPoints'])->name('customers.points');
    });
    Route::get('customers/{customer}', [C\CustomerController::class, 'show'])->name('customers.show')->middleware('perm:customers.view');

    Route::middleware('perm:promotions.manage')->group(function () {
        Route::resource('promotions', C\PromotionController::class)->except(['show']);
        Route::resource('vouchers', C\VoucherController::class)->except(['show', 'create', 'edit']);
    });

    // ===== Persediaan =====
    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::middleware('perm:inventory.view')->group(function () {
            Route::get('stock', [C\StockController::class, 'index'])->name('stock');
            Route::get('card/{product}', [C\StockController::class, 'card'])->name('card');
            Route::get('movements', [C\StockController::class, 'movements'])->name('movements');
            Route::get('batches', [C\StockController::class, 'batches'])->name('batches');
        });
        Route::middleware('perm:inventory.adjust')->group(function () {
            Route::get('adjustments', [C\AdjustmentController::class, 'index'])->name('adjustments.index');
            Route::get('adjustments/create', [C\AdjustmentController::class, 'create'])->name('adjustments.create');
            Route::post('adjustments', [C\AdjustmentController::class, 'store'])->name('adjustments.store');
            Route::get('adjustments/{adjustment}', [C\AdjustmentController::class, 'show'])->name('adjustments.show');
        });
        Route::middleware('perm:inventory.opname')->group(function () {
            Route::get('opnames', [C\OpnameController::class, 'index'])->name('opnames.index');
            Route::post('opnames', [C\OpnameController::class, 'store'])->name('opnames.store');
            Route::get('opnames/{opname}', [C\OpnameController::class, 'show'])->name('opnames.show');
            Route::put('opnames/{opname}', [C\OpnameController::class, 'update'])->name('opnames.update');
            Route::post('opnames/{opname}/complete', [C\OpnameController::class, 'complete'])->name('opnames.complete');
            Route::post('opnames/{opname}/cancel', [C\OpnameController::class, 'cancel'])->name('opnames.cancel');
            Route::get('opnames/{opname}/print', [C\OpnameController::class, 'print'])->name('opnames.print');
        });
        Route::middleware('perm:inventory.transfer')->group(function () {
            Route::get('transfers', [C\TransferController::class, 'index'])->name('transfers.index');
            Route::get('transfers/create', [C\TransferController::class, 'create'])->name('transfers.create');
            Route::post('transfers', [C\TransferController::class, 'store'])->name('transfers.store');
            Route::get('transfers/{transfer}', [C\TransferController::class, 'show'])->name('transfers.show');
        });
        Route::get('product-lookup', [C\StockController::class, 'lookup'])->name('lookup');
    });

    // ===== Pembelian =====
    Route::prefix('purchasing')->name('purchasing.')->group(function () {
        Route::get('requests', [C\PurchaseRequestController::class, 'index'])->name('requests.index')->middleware('perm:purchase.request,purchase.approve');
        Route::get('requests/create', [C\PurchaseRequestController::class, 'create'])->name('requests.create')->middleware('perm:purchase.request');
        Route::post('requests', [C\PurchaseRequestController::class, 'store'])->name('requests.store')->middleware('perm:purchase.request');
        Route::get('requests/{purchaseRequest}', [C\PurchaseRequestController::class, 'show'])->name('requests.show')->middleware('perm:purchase.request,purchase.approve');
        Route::post('requests/{purchaseRequest}/submit', [C\PurchaseRequestController::class, 'submit'])->name('requests.submit')->middleware('perm:purchase.request');
        Route::post('requests/{purchaseRequest}/decide', [C\PurchaseRequestController::class, 'decide'])->name('requests.decide')->middleware('perm:purchase.approve');
        Route::post('requests/{purchaseRequest}/convert', [C\PurchaseRequestController::class, 'convert'])->name('requests.convert')->middleware('perm:purchase.order');

        Route::get('orders', [C\PurchaseOrderController::class, 'index'])->name('orders.index');
        Route::get('orders/create', [C\PurchaseOrderController::class, 'create'])->name('orders.create')->middleware('perm:purchase.order');
        Route::post('orders', [C\PurchaseOrderController::class, 'store'])->name('orders.store')->middleware('perm:purchase.order');
        Route::get('orders/{order}', [C\PurchaseOrderController::class, 'show'])->name('orders.show');
        Route::get('orders/{order}/print', [C\PurchaseOrderController::class, 'print'])->name('orders.print');
        Route::post('orders/{order}/submit', [C\PurchaseOrderController::class, 'submit'])->name('orders.submit')->middleware('perm:purchase.order');
        Route::post('orders/{order}/decide', [C\PurchaseOrderController::class, 'decide'])->name('orders.decide')->middleware('perm:purchase.approve');
        Route::post('orders/{order}/cancel', [C\PurchaseOrderController::class, 'cancel'])->name('orders.cancel')->middleware('perm:purchase.order');

        Route::get('receipts', [C\GoodsReceiptController::class, 'index'])->name('receipts.index')->middleware('perm:purchase.receive,purchase.order,purchase.invoice');
        Route::get('receipts/create/{order}', [C\GoodsReceiptController::class, 'create'])->name('receipts.create')->middleware('perm:purchase.receive');
        Route::post('receipts/{order}', [C\GoodsReceiptController::class, 'store'])->name('receipts.store')->middleware('perm:purchase.receive');
        Route::get('receipts/{receipt}', [C\GoodsReceiptController::class, 'show'])->name('receipts.show')->middleware('perm:purchase.receive,purchase.order,purchase.invoice');

        Route::middleware('perm:purchase.invoice')->group(function () {
            Route::get('invoices', [C\PurchaseInvoiceController::class, 'index'])->name('invoices.index');
            Route::get('invoices/{invoice}', [C\PurchaseInvoiceController::class, 'show'])->name('invoices.show');
            Route::post('invoices/{invoice}/pay', [C\PurchaseInvoiceController::class, 'pay'])->name('invoices.pay');
        });
        Route::middleware('perm:purchase.return')->group(function () {
            Route::get('returns', [C\PurchaseReturnController::class, 'index'])->name('returns.index');
            Route::get('returns/create', [C\PurchaseReturnController::class, 'create'])->name('returns.create');
            Route::post('returns', [C\PurchaseReturnController::class, 'store'])->name('returns.store');
            Route::get('returns/{return}', [C\PurchaseReturnController::class, 'show'])->name('returns.show');
        });
    });

    // ===== AI =====
    Route::prefix('ai')->name('ai.')->group(function () {
        Route::middleware('perm:ai.view')->group(function () {
            Route::get('/', [C\AiController::class, 'index'])->name('index');
            Route::get('recommendations', [C\AiController::class, 'recommendations'])->name('recommendations');
            Route::get('models', [C\AiController::class, 'models'])->name('models');
            Route::get('product/{product}', [C\AiController::class, 'product'])->name('product');
            Route::get('product/{product}/plot.png', [C\AiController::class, 'plot'])->name('plot');
            Route::get('job-status', [C\AiController::class, 'jobStatus'])->name('job-status');
            Route::get('jobs/{job}', [C\AiController::class, 'job'])->name('job');
            Route::get('export', [C\AiController::class, 'export'])->name('export');
            Route::get('health', [C\AiController::class, 'health'])->name('health');
        });
        Route::middleware('perm:ai.manage')->group(function () {
            Route::post('run/{type}', [C\AiController::class, 'run'])->name('run')->where('type', 'train|retrain|predict|compare');
        });
        Route::post('recommendations/to-request', [C\AiController::class, 'toPurchaseRequest'])->name('to-request')->middleware('perm:purchase.request');
    });

    // ===== Laporan =====
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('sales', [C\ReportController::class, 'sales'])->name('sales')->middleware('perm:reports.sales');
        Route::get('finance', [C\ReportController::class, 'finance'])->name('finance')->middleware('perm:reports.finance');
        Route::get('inventory', [C\ReportController::class, 'inventory'])->name('inventory')->middleware('perm:reports.inventory');
        Route::get('ai', [C\ReportController::class, 'ai'])->name('ai')->middleware('perm:reports.ai');
        Route::get('promotions', [C\ReportController::class, 'promotions'])->name('promotions')->middleware('perm:reports.promotions');
    });
    Route::middleware('perm:expenses.manage')->group(function () {
        Route::get('expenses', [C\ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('expenses', [C\ExpenseController::class, 'store'])->name('expenses.store');
        Route::delete('expenses/{expense}', [C\ExpenseController::class, 'destroy'])->name('expenses.destroy');
    });

    // ===== Sistem =====
    Route::prefix('system')->group(function () {
        Route::middleware('perm:settings.manage,ai.config')->group(function () {
            Route::get('settings', [C\SettingController::class, 'edit'])->name('settings.edit');
            Route::put('settings', [C\SettingController::class, 'update'])->name('settings.update');
        });
        Route::middleware('perm:settings.manage')->group(function () {
            Route::resource('holidays', C\HolidayController::class)->only(['index', 'store', 'destroy']);
        });
        Route::middleware('perm:locations.manage')->group(function () {
            Route::resource('locations', C\LocationController::class)->only(['index', 'store', 'update']);
        });
        Route::middleware('perm:users.manage')->group(function () {
            Route::resource('users', C\UserController::class)->except(['show', 'create', 'edit']);
        });
        Route::middleware('perm:roles.manage')->group(function () {
            Route::get('roles', [C\RoleController::class, 'index'])->name('roles.index');
            Route::post('roles', [C\RoleController::class, 'store'])->name('roles.store');
            Route::get('roles/{role}', [C\RoleController::class, 'edit'])->name('roles.edit');
            Route::put('roles/{role}', [C\RoleController::class, 'update'])->name('roles.update');
            Route::delete('roles/{role}', [C\RoleController::class, 'destroy'])->name('roles.destroy');
        });
        Route::get('audit', [C\AuditLogController::class, 'index'])->name('audit.index')->middleware('perm:audit.view');
        Route::middleware('perm:backup.manage')->group(function () {
            Route::get('backups', [C\BackupController::class, 'index'])->name('backups.index');
            Route::post('backups', [C\BackupController::class, 'store'])->name('backups.store');
            Route::get('backups/download-now', [C\BackupController::class, 'downloadNow'])->name('backups.download-now');
            Route::get('backups/{backup}/download', [C\BackupController::class, 'download'])->name('backups.download');
            Route::post('backups/{backup}/restore', [C\BackupController::class, 'restore'])->name('backups.restore');
            Route::post('backups/upload-restore', [C\BackupController::class, 'uploadRestore'])->name('backups.upload-restore');
            Route::delete('backups/{backup}', [C\BackupController::class, 'destroy'])->name('backups.destroy');
        });
    });
});
