<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\OwnerController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PurchasingController;
use App\Http\Controllers\SalesController;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Public Invoice View & Server-Side A4 PDF Download (WhatsApp Link & Riwayat Invoice)
Route::get('/invoices/{invoice_number}', [\App\Http\Controllers\SalesController::class, 'publicInvoice'])->name('invoices.public');
Route::get('/invoices/{invoice_number}/pdf', [\App\Http\Controllers\SalesController::class, 'downloadInvoicePdf'])->name('invoices.pdf');

Route::middleware(['auth'])->group(function () {
    Route::middleware(['role:owner,manager'])->group(function () {
        Route::get('/owner/dashboard', [OwnerController::class, 'dashboard'])->name('owner.dashboard');
        Route::get('/owner/export-analytics', [OwnerController::class, 'exportAnalytics'])->name('owner.export-analytics');
        Route::resource('users', \App\Http\Controllers\UserController::class);
        Route::resource('materials', \App\Http\Controllers\MaterialController::class)->except(['create', 'show', 'edit']);
    });

    Route::middleware(['role:owner'])->group(function () {
        // Branch Management (Owner Only - No Manager Access)
        Route::post('/branches/sync-catalog', [\App\Http\Controllers\BranchController::class, 'syncCatalog'])->name('branches.sync-catalog');
        Route::resource('branches', \App\Http\Controllers\BranchController::class)->except(['create', 'show', 'edit']);
    });

    // Customer Directory & Search (Owner, Manager, Cashier)
    Route::get('/customers/search', [\App\Http\Controllers\CustomerController::class, 'search'])->name('customers.search');
    Route::resource('customers', \App\Http\Controllers\CustomerController::class);

    // Profile & Digital Signature
    Route::get('/profile', [\App\Http\Controllers\ProfileController::class, 'index'])->name('profile.index');
    Route::post('/profile/biodata', [\App\Http\Controllers\ProfileController::class, 'updateBiodata'])->name('profile.biodata');
    Route::post('/profile/signature', [\App\Http\Controllers\ProfileController::class, 'updateSignature'])->name('profile.signature');
    Route::post('/profile/password', [\App\Http\Controllers\ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/profile/whatsapp-gateway', [\App\Http\Controllers\ProfileController::class, 'updateWhatsAppGateway'])->name('profile.whatsapp-gateway');

    Route::middleware(['role:purchasing,owner,manager'])->group(function () {
        Route::get('/purchasing', [PurchasingController::class, 'index'])->name('purchasing.index');
        Route::get('/purchasing/create', [PurchasingController::class, 'create'])->name('purchasing.create');
        Route::get('/purchasing/history', [PurchasingController::class, 'history'])->name('purchasing.history');
        Route::post('/purchasing', [PurchasingController::class, 'store'])->name('purchasing.store');
        Route::post('/purchasing/{purchase}/approve', [PurchasingController::class, 'approve'])->name('purchasing.approve');
        Route::post('/purchasing/{purchase}/pay', [PurchasingController::class, 'pay'])->name('purchasing.pay');
        Route::delete('/purchasing/{purchase}', [PurchasingController::class, 'destroy'])->name('purchasing.destroy');
        
        // Purchase Plans (Bundle RFQ & Owner Approval)
        Route::get('/purchasing/plans', [\App\Http\Controllers\PurchasePlanController::class, 'index'])->name('purchasing.plans.index');
        Route::get('/purchasing/plans/create', [\App\Http\Controllers\PurchasePlanController::class, 'create'])->name('purchasing.plans.create');
        Route::post('/purchasing/plans', [\App\Http\Controllers\PurchasePlanController::class, 'store'])->name('purchasing.plans.store');
        Route::get('/purchasing/plans/{plan}', [\App\Http\Controllers\PurchasePlanController::class, 'show'])->name('purchasing.plans.show');
        // RFQ & Purchase Plan Management
        Route::resource('purchasing/plans', \App\Http\Controllers\PurchasePlanController::class)->names('purchasing.plans');
        Route::post('purchasing/plans/{plan}/submit-rfq', [\App\Http\Controllers\PurchasePlanController::class, 'submitRfq'])->name('purchasing.plans.submit-rfq');
        Route::post('purchasing/plans/{plan}/approve', [\App\Http\Controllers\PurchasePlanController::class, 'approve'])->name('purchasing.plans.approve');
        Route::post('purchasing/plans/{plan}/reject', [\App\Http\Controllers\PurchasePlanController::class, 'reject'])->name('purchasing.plans.reject');
        Route::post('purchasing/plans/{plan}/pay', [\App\Http\Controllers\PurchasePlanController::class, 'pay'])->name('purchasing.plans.pay');
        Route::get('purchasing/plans/{plan}/pdf', [\App\Http\Controllers\PurchasePlanController::class, 'exportPdf'])->name('purchasing.plans.pdf');

        // Master Suppliers & Bank Accounts
        Route::resource('suppliers', \App\Http\Controllers\SupplierController::class)->except(['create', 'show', 'edit']);
    });

    // POS Terminal & Cashier Register (Cashier, Operator Cek Harga, Sales Desk, and Manager/Owner)
    Route::middleware(['role:cashier,operator,sales,manager,owner'])->group(function () {
        Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
        Route::post('/pos/checkout', [PosController::class, 'checkout'])->name('pos.checkout');
        Route::post('/pos/split-checkout', [PosController::class, 'splitCheckout'])->name('pos.split-checkout');
        Route::get('/pos/drafts', [PosController::class, 'getDrafts'])->name('pos.drafts');
        Route::post('/pos/drafts/{id}/settle', [PosController::class, 'settleDraft'])->name('pos.drafts.settle');
        Route::delete('/pos/drafts/{id}', [PosController::class, 'deleteDraft'])->name('pos.drafts.delete');
        Route::post('/cashier-shift/open', [\App\Http\Controllers\CashierShiftController::class, 'openShift'])->name('cashier-shift.open');
        Route::post('/cashier-shift/close', [\App\Http\Controllers\CashierShiftController::class, 'closeShift'])->name('cashier-shift.close');
    });

    // Orders, Invoices, and Receivables Monitoring (Cashier, Manager, and Owner)
    Route::middleware(['role:cashier,owner,manager'])->group(function () {
        Route::get('/sales', [SalesController::class, 'index'])->name('sales.index');
        Route::get('/sales/receivables', [SalesController::class, 'receivables'])->name('sales.receivables');
        Route::get('/sales/{id}/edit', [SalesController::class, 'edit'])->name('sales.edit');
        Route::put('/sales/{id}', [SalesController::class, 'update'])->name('sales.update');
        Route::post('/sales/{id}/settle', [SalesController::class, 'settle'])->name('sales.settle');
        Route::patch('/sales/{id}/status', [SalesController::class, 'updateOrderStatus'])->name('sales.status');
        Route::get('/sales/{id}/receipt', [SalesController::class, 'receipt'])->name('sales.receipt');
        Route::post('/sales/send-whatsapp-pdf', [SalesController::class, 'sendWhatsAppPdf'])->name('sales.send-whatsapp-pdf');
        Route::post('/sales/{id}/refund', [SalesController::class, 'refund'])->name('sales.refund');
        Route::delete('/sales/{id}', [SalesController::class, 'destroy'])->name('sales.destroy');

        // Tutup Kasir Harian & Laporan Tutup Hari (Daily Closing Report)
        Route::post('daily-closing/boss-withdrawal', [\App\Http\Controllers\DailyClosingController::class, 'storeBossWithdrawal'])->name('daily-closing.boss-withdrawal.store');
        Route::delete('daily-closing/boss-withdrawal/{id}', [\App\Http\Controllers\DailyClosingController::class, 'destroyBossWithdrawal'])->name('daily-closing.boss-withdrawal.destroy');
        Route::resource('daily-closing', \App\Http\Controllers\DailyClosingController::class);
        Route::post('daily-closing/{id}/verify', [\App\Http\Controllers\DailyClosingController::class, 'verify'])->name('daily-closing.verify');
    });

    // Cetak di Luar / Vendor Outsource Module (5-Stage Pipeline)
    Route::middleware(['role:cashier,owner,manager,sales,operator'])->prefix('cetak-luar')->name('outsource-orders.')->group(function () {
        Route::get('/', [\App\Http\Controllers\OutsourceOrderController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\OutsourceOrderController::class, 'store'])->name('store');
        Route::get('/{id}', [\App\Http\Controllers\OutsourceOrderController::class, 'show'])->name('show');
        Route::put('/{id}', [\App\Http\Controllers\OutsourceOrderController::class, 'update'])->name('update');
        Route::get('/{id}/receipt', [\App\Http\Controllers\OutsourceOrderController::class, 'receipt'])->name('receipt');
        Route::post('/{id}/submit-vendor', [\App\Http\Controllers\OutsourceOrderController::class, 'submitVendorHpp'])->name('submit-vendor');
        Route::post('/{id}/approve', [\App\Http\Controllers\OutsourceOrderController::class, 'approve'])->name('approve');
        Route::post('/{id}/reject', [\App\Http\Controllers\OutsourceOrderController::class, 'reject'])->name('reject');
        Route::post('/{id}/pass-qc', [\App\Http\Controllers\OutsourceOrderController::class, 'passQc'])->name('pass-qc');
        Route::post('/{id}/close', [\App\Http\Controllers\OutsourceOrderController::class, 'closeOrder'])->name('close');
    });

    // ==========================================
    // FINANCE MODULE (Owner & Manager)
    // ==========================================
    Route::middleware(['role:owner,manager'])->group(function () {
        Route::get('/finance-dashboard', [\App\Http\Controllers\FinanceDashboardController::class, 'index'])->name('dashboard');
        
        // Master Akun
        Route::resource('accounts', \App\Http\Controllers\AccountController::class);
        Route::patch('accounts/{account}/toggle-status', [\App\Http\Controllers\AccountController::class, 'toggleStatus'])->name('accounts.toggle-status');
        
        // Transaksi Kas
        Route::resource('kas-masuk', \App\Http\Controllers\CashInController::class)->except(['show', 'edit']);
        Route::resource('kas-keluar', \App\Http\Controllers\CashOutController::class)->except(['show', 'edit']);
        
        // Laporan
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/cash-balance', [\App\Http\Controllers\Report\CashBalanceController::class, 'index'])->name('cash-balance');
            Route::get('/cash-mutation', [\App\Http\Controllers\Report\CashMutationController::class, 'index'])->name('cash-mutation');
            Route::get('/cash-in', [\App\Http\Controllers\Report\CashInReportController::class, 'index'])->name('cash-in');
            Route::get('/cash-out', [\App\Http\Controllers\Report\CashOutReportController::class, 'index'])->name('cash-out');
            Route::get('/sales', [\App\Http\Controllers\Report\SalesReportController::class, 'index'])->name('sales');
            Route::get('/expenses', [\App\Http\Controllers\Report\ExpenseReportController::class, 'index'])->name('expenses');
            Route::get('/profit-loss', [\App\Http\Controllers\Report\ProfitLossController::class, 'index'])->name('profit-loss');
            Route::get('/profit-loss/export-pdf', [\App\Http\Controllers\Report\ProfitLossController::class, 'exportPdf'])->name('profit-loss.export-pdf');
            Route::post('/profit-loss/archive', [\App\Http\Controllers\Report\ProfitLossController::class, 'storeArchive'])->name('profit-loss.archive.store');
            Route::get('/profit-loss/archive/{id}/download', [\App\Http\Controllers\Report\ProfitLossController::class, 'downloadArchive'])->name('profit-loss.archive.download');
            Route::delete('/profit-loss/archive/{id}', [\App\Http\Controllers\Report\ProfitLossController::class, 'destroyArchive'])->name('profit-loss.archive.destroy');

            Route::get('/product-sales', [\App\Http\Controllers\Report\ProductSalesReportController::class, 'index'])->name('product-sales');
            Route::get('/product-sales/export-pdf', [\App\Http\Controllers\Report\ProductSalesReportController::class, 'exportPdf'])->name('product-sales.export-pdf');
            Route::post('/product-sales/archive', [\App\Http\Controllers\Report\ProductSalesReportController::class, 'storeArchive'])->name('product-sales.archive.store');
            Route::get('/product-sales/archive/{id}/download', [\App\Http\Controllers\Report\ProductSalesReportController::class, 'downloadArchive'])->name('product-sales.archive.download');
            Route::delete('/product-sales/archive/{id}', [\App\Http\Controllers\Report\ProductSalesReportController::class, 'destroyArchive'])->name('product-sales.archive.destroy');

            Route::get('/inter-branch-settlement', [\App\Http\Controllers\Report\InterBranchSettlementController::class, 'index'])->name('inter-branch-settlement');
            Route::get('/inter-branch-settlement/export-excel', [\App\Http\Controllers\Report\InterBranchSettlementController::class, 'exportExcel'])->name('inter-branch-settlement.export-excel');
        });
    });

    // Owner-only Reports
    Route::middleware(['role:owner'])->prefix('reports')->name('reports.')->group(function () {
        Route::get('/machine-sales', [\App\Http\Controllers\Report\MachineSalesReportController::class, 'index'])->name('machine-sales');
        Route::get('/machine-sales/export-excel', [\App\Http\Controllers\Report\MachineSalesReportController::class, 'exportExcel'])->name('machine-sales.export-excel');
    });

    // ==========================================
    // STOCK MODULE (Manager & Owner Dropdown)
    // ==========================================
    Route::middleware(['role:owner,manager,cashier,operator'])->prefix('stock')->name('stock.')->group(function () {
        Route::get('/inventory', [\App\Http\Controllers\StockController::class, 'index'])->name('index');
        Route::get('/inspection', [\App\Http\Controllers\StockController::class, 'inspection'])->name('inspection');
        Route::get('/rejected', [\App\Http\Controllers\StockController::class, 'rejected'])->name('rejected');
        Route::post('/materials', [\App\Http\Controllers\StockController::class, 'storeProduct'])->name('store');
        Route::put('/materials/{material}', [\App\Http\Controllers\StockController::class, 'update'])->name('update');
        Route::post('/purchases/{purchase}/verify', [\App\Http\Controllers\StockController::class, 'verify'])->name('purchases.verify');
        Route::post('/purchases/{purchase}/reject', [\App\Http\Controllers\StockController::class, 'reject'])->name('purchases.reject');
        Route::post('/waste', [\App\Http\Controllers\StockController::class, 'storeWaste'])->name('waste.store');
    });

    // Central Consolidated Master Product & Cross-Branch Stock (Owner & Manager)
    Route::middleware(['role:owner,manager,manajer_cabang'])->prefix('stock')->name('stock.')->group(function () {
        Route::get('/central', [\App\Http\Controllers\StockController::class, 'central'])->name('central');
    });

    // ==========================================
    // BANNER PRODUCTION WORKSTATION (Queue & Roll Allocator)
    // ==========================================
    Route::middleware(['role:owner,manager,cashier,operator'])->prefix('production')->name('production.')->group(function () {
        Route::get('/banner', [\App\Http\Controllers\BannerProductionController::class, 'index'])->name('banner.index');
        Route::post('/banner/execute', [\App\Http\Controllers\BannerProductionController::class, 'executePrint'])->name('banner.execute');
        Route::post('/banner/opname', [\App\Http\Controllers\BannerProductionController::class, 'storeOpname'])->name('banner.opname');
        Route::post('/banner/handover/{id}', [\App\Http\Controllers\BannerProductionController::class, 'handoverToCustomer'])->name('banner.handover');
        Route::get('/banner/rolls/{materialId}', [\App\Http\Controllers\BannerProductionController::class, 'getRollsByMaterial'])->name('banner.rolls');
    });

    // ==========================================
    // HRIS MODULE (Kepala Toko / Manager & Owner Only)
    // Absensi Face Recognition + Live Cam Stamp + Data Karyawan + Lokasi Geofence
    // ==========================================
    Route::middleware(['role:owner,manager,manajer_cabang'])->prefix('hris')->name('hris.')->group(function () {
        // Root entry -> langsung ke Absensi Kiosk
        Route::get('/', fn () => redirect()->route('hris.attendance.kiosk'))->name('index');

        // Absensi Kiosk & Rekap Kehadiran
        Route::get('/absensi', [\App\Http\Controllers\Hris\AttendanceController::class, 'kiosk'])->name('attendance.kiosk');
        Route::get('/absensi/server-time', [\App\Http\Controllers\Hris\AttendanceController::class, 'serverTime'])->name('attendance.server-time');
        Route::post('/absensi/record', [\App\Http\Controllers\Hris\AttendanceController::class, 'record'])->name('attendance.record');
        Route::get('/absensi/rekap', [\App\Http\Controllers\Hris\AttendanceController::class, 'history'])->name('attendance.history');

        // Master Data Karyawan & Registrasi Wajah
        Route::get('/karyawan', [\App\Http\Controllers\Hris\EmployeeController::class, 'index'])->name('employees.index');
        Route::post('/karyawan', [\App\Http\Controllers\Hris\EmployeeController::class, 'store'])->name('employees.store');
        Route::put('/karyawan/{employee}', [\App\Http\Controllers\Hris\EmployeeController::class, 'update'])->name('employees.update');
        Route::post('/karyawan/{employee}/register-face', [\App\Http\Controllers\Hris\EmployeeController::class, 'registerFace'])->name('employees.register-face');
        Route::delete('/karyawan/{employee}', [\App\Http\Controllers\Hris\EmployeeController::class, 'destroy'])->name('employees.destroy');

        // Pengaturan Titik Lokasi Cabang (Google Maps & Radius 100m)
        Route::get('/pengaturan/lokasi', [\App\Http\Controllers\Hris\AttendanceController::class, 'locations'])->name('locations.index');
        Route::post('/pengaturan/lokasi/parse-maps', [\App\Http\Controllers\Hris\AttendanceController::class, 'parseMapsLink'])->name('locations.parse-maps');
        Route::put('/pengaturan/lokasi/{branch}', [\App\Http\Controllers\Hris\AttendanceController::class, 'updateLocation'])->name('locations.update');

        // Redirect URL lama agar bookmark/tab sebelumnya tetap berfungsi
        Route::get('/attendance', fn () => redirect()->route('hris.attendance.kiosk'));
        Route::get('/attendance/history', fn () => redirect()->route('hris.attendance.history'));
        Route::get('/employees', fn () => redirect()->route('hris.employees.index'));
        Route::get('/locations', fn () => redirect()->route('hris.locations.index'));

        // Serving media foto wajah & cam stamp secara aman
        Route::get('/media/{path}', [\App\Http\Controllers\Hris\AttendanceController::class, 'media'])
            ->where('path', '.*')
            ->name('media');
    });
});
