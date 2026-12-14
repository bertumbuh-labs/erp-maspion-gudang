<?php

use App\Http\Controllers\EditLockReleaseController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\PurchaseOrderExportController;
use App\Http\Controllers\ReceiptExportController;
use App\Http\Controllers\ShipmentExportController;
use App\Http\Controllers\StockDocumentExportController;
use App\Http\Controllers\StockReportExportController;
use App\Http\Controllers\StopImpersonationController;
use App\Livewire\Admin\AuditLogs;
use App\Livewire\Admin\ClaudeAccess;
use App\Livewire\Admin\EditLockList;
use App\Livewire\Admin\Settings;
use App\Livewire\Admin\Users;
use App\Livewire\Auth\ChangePassword;
use App\Livewire\Auth\Login;
use App\Livewire\Dashboard;
use App\Livewire\Master;
use App\Livewire\Transaksi;
use App\Models\Adjustment;
use App\Models\Conversion;
use App\Models\Issue;
use App\Models\ProductionReturn;
use App\Models\Transfer;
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
    Route::post('/kunci-edit/lepas', EditLockReleaseController::class)->name('edit-locks.release');
    Route::post('/admin/users/kembali', StopImpersonationController::class)->name('impersonate.stop');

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
            Route::get('/coating', Master\Coatings::class)->name('coatings');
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
            Route::get('/kiriman/{document}/pdf', [ShipmentExportController::class, 'pdf'])->whereNumber('document')->name('shipments.pdf');
            Route::get('/kiriman/{document}/excel', [ShipmentExportController::class, 'excel'])->whereNumber('document')->name('shipments.excel');
            Route::get('/penerimaan/{document}/pdf', [ReceiptExportController::class, 'pdf'])->whereNumber('document')->name('receipts.pdf');
            Route::get('/penerimaan/{document}/excel', [ReceiptExportController::class, 'excel'])->whereNumber('document')->name('receipts.excel');

            $stockDocuments = [
                'issues' => ['pemakaian', Issue::class],
                'transfers' => ['transfer', Transfer::class],
                'returns' => ['retur-produksi', ProductionReturn::class],
                'conversions' => ['konversi', Conversion::class],
                'adjustments' => ['opname', Adjustment::class],
            ];

            foreach ($stockDocuments as $name => [$path, $model]) {
                Route::get("/{$path}/{document}/pdf", [StockDocumentExportController::class, 'pdf'])->whereNumber('document')->defaults('model', $model)->name("{$name}.pdf");
                Route::get("/{$path}/{document}/excel", [StockDocumentExportController::class, 'excel'])->whereNumber('document')->defaults('model', $model)->name("{$name}.excel");
            }

            Route::get('/stok', Transaksi\StockOverview::class)->name('stock');
            Route::get('/stok/pdf', [StockReportExportController::class, 'overviewPdf'])->name('stock.pdf');
            Route::get('/stok/excel', [StockReportExportController::class, 'overviewExcel'])->name('stock.excel');
            Route::get('/kartu-stok', Transaksi\StockCard::class)->name('stock-card');
            Route::get('/kartu-stok/pdf', [StockReportExportController::class, 'cardPdf'])->name('stock-card.pdf');
            Route::get('/kartu-stok/excel', [StockReportExportController::class, 'cardExcel'])->name('stock-card.excel');
            Route::get('/periode', Transaksi\PeriodClosings::class)->middleware('permission:period.close')->name('periods');
        });

        Route::get('/notifikasi', Transaksi\Notifications::class)->name('trx.notifications');

        Route::get('/admin/users', Users::class)
            ->middleware('permission:user.manage')
            ->name('admin.users');

        Route::get('/admin/audit', AuditLogs::class)
            ->middleware('permission:audit.view')
            ->name('admin.audit');

        Route::get('/admin/kunci-edit', EditLockList::class)->name('admin.edit-locks');

        Route::get('/admin/pengaturan', Settings::class)
            ->middleware('permission:settings.manage')
            ->name('admin.settings');

        Route::get('/admin/claude', ClaudeAccess::class)
            ->middleware('permission:mcp.manage')
            ->name('admin.claude');
    });
});
