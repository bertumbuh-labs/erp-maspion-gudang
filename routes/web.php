<?php

use App\Http\Controllers\LogoutController;
use App\Http\Controllers\PurchaseOrderExportController;
use App\Livewire\Admin\ClaudeAccess;
use App\Livewire\Admin\Users;
use App\Livewire\Auth\ChangePassword;
use App\Livewire\Auth\Login;
use App\Livewire\Dashboard;
use App\Livewire\Master;
use App\Livewire\Transaksi;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => Auth::check()
    ? redirect()->route('dashboard')
    : redirect()->route('login'));

Route::get('/login', Login::class)
    ->middleware(['guest', 'throttle:60,1'])
    ->name('login');

Route::middleware('auth')->group(function () {
    Route::post('/logout', LogoutController::class)->name('logout');

    Route::get('/password/change', ChangePassword::class)
        ->middleware('active')
        ->name('password.change');

    Route::middleware(['active', 'password.changed'])->group(function () {
        Route::get('/dashboard', Dashboard::class)
            ->middleware('permission:dashboard.view')
            ->name('dashboard');

        Route::prefix('master')->name('master.')->middleware('permission:master.view')->group(function () {
            Route::get('/', Master\Index::class)->name('index');
            Route::get('/bahan', Master\Materials::class)->name('materials');
            Route::get('/bahan/{material}', Master\MaterialDetail::class)->name('materials.show');
            Route::get('/produk', Master\Products::class)->name('products');
            Route::get('/produk/{product}', Master\ProductDetail::class)->name('products.show');
            Route::get('/supplier', Master\Suppliers::class)->name('suppliers');
            Route::get('/gudang', Master\Warehouses::class)->name('warehouses');
            Route::get('/divisi', Master\Divisions::class)->name('divisions');
            Route::get('/mesin', Master\Machines::class)->name('machines');
            Route::get('/alloy', Master\Alloys::class)->name('alloys');
            Route::get('/temper', Master\Tempers::class)->name('tempers');
            Route::get('/kelompok-produk', Master\ProductCategories::class)->name('categories');
        });

        Route::name('trx.')->middleware('permission:trx.view')->group(function () {
            $documents = [
                'orders' => ['order', Transaksi\PurchaseOrderIndex::class, Transaksi\PurchaseOrderForm::class],
                'shipments' => ['kiriman', Transaksi\ShipmentIndex::class, Transaksi\ShipmentForm::class],
                'receipts' => ['penerimaan', Transaksi\ReceiptIndex::class, Transaksi\ReceiptForm::class],
                'issues' => ['pemakaian', Transaksi\IssueIndex::class, Transaksi\IssueForm::class],
                'transfers' => ['transfer', Transaksi\TransferIndex::class, Transaksi\TransferForm::class],
                'returns' => ['retur-produksi', Transaksi\ProductionReturnIndex::class, Transaksi\ProductionReturnForm::class],
                'conversions' => ['konversi', Transaksi\ConversionIndex::class, Transaksi\ConversionForm::class],
                'adjustments' => ['opname', Transaksi\AdjustmentIndex::class, Transaksi\AdjustmentForm::class],
            ];

            foreach ($documents as $name => [$path, $index, $form]) {
                Route::get("/{$path}", $index)->name("{$name}.index");
                Route::get("/{$path}/baru", $form)->middleware('permission:trx.create')->name("{$name}.create");
                Route::get("/{$path}/{document}", $form)->whereNumber('document')->name("{$name}.edit");
            }

            Route::get('/order/{document}/pdf', [PurchaseOrderExportController::class, 'pdf'])->whereNumber('document')->name('orders.pdf');
            Route::get('/order/{document}/excel', [PurchaseOrderExportController::class, 'excel'])->whereNumber('document')->name('orders.excel');

            Route::get('/stok', Transaksi\StockOverview::class)->name('stock');
            Route::get('/kartu-stok', Transaksi\StockCard::class)->name('stock-card');
            Route::get('/periode', Transaksi\PeriodClosings::class)->middleware('permission:period.close')->name('periods');
        });

        Route::get('/notifikasi', Transaksi\Notifications::class)->name('trx.notifications');

        Route::get('/admin/users', Users::class)
            ->middleware('permission:user.manage')
            ->name('admin.users');

        Route::get('/admin/claude', ClaudeAccess::class)
            ->middleware('permission:mcp.manage')
            ->name('admin.claude');
    });
});
