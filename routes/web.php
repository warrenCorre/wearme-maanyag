<?php

use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AssistantConversationController;
use App\Http\Controllers\AssistantSavedReportController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CashierController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryAdjustmentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Controllers\ProfileVerificationController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\RecordsBackupController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleRefundController;
use App\Http\Controllers\SalesTransactionController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UnpaidPaymentController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $user = auth()->user();

    if ($user === null || $user->status !== 'active') {
        return redirect()->route('login');
    }

    return match ($user->role) {
        'store_owner' => redirect()->route('dashboard'),
        'cashier' => redirect()->route('sales.create'),
        default => redirect()->route('login'),
    };
});

Route::view('/policies', 'policies')->name('policies');

Route::get('/forgot-password', [AuthController::class, 'showForgotPasswordForm'])
    ->name('password.request');

Route::post('/forgot-password', [AuthController::class, 'sendResetLinkEmail'])
    ->middleware('throttle:5,1,password-email:')
    ->name('password.email');

Route::get('/reset-password/{token}', [AuthController::class, 'showResetPasswordForm'])
    ->name('password.reset');

Route::post('/reset-password', [AuthController::class, 'resetPassword'])
    ->middleware('throttle:10,1,password-reset:')
    ->name('password.update');

Route::get('/password-changed', [AuthController::class, 'showPasswordChanged'])
    ->name('password.changed');

Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');

Route::post('/login', [AuthController::class, 'login'])->name('login.authenticate');

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::get('/still-here', [AuthController::class, 'touch'])
    ->middleware('auth')
    ->name('session.touch');

Route::get('/profile', [ProfileController::class, 'show'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('profile.show');

Route::get('/profile/edit', [ProfileController::class, 'edit'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('profile.edit');

Route::patch('/profile', [ProfileController::class, 'update'])
    ->middleware(['auth', 'role:store_owner,cashier', 'throttle:10,1'])
    ->name('profile.update');

Route::middleware(['auth', 'role:store_owner,cashier'])->group(function (): void {
    Route::get('/profile/change/{purpose}', [ProfileVerificationController::class, 'show'])
        ->whereIn('purpose', ['email', 'password'])->name('profile.verification.show');
    Route::post('/profile/change/{purpose}', [ProfileVerificationController::class, 'send'])
        ->whereIn('purpose', ['email', 'password'])->middleware('throttle:5,1,profile-send:')->name('profile.verification.send');
    Route::patch('/profile/change/{purpose}', [ProfileVerificationController::class, 'confirm'])
        ->whereIn('purpose', ['email', 'password'])->middleware('throttle:10,1,profile-confirm:')->name('profile.verification.confirm');
    Route::get('/profile/change/{purpose}/code', [ProfileVerificationController::class, 'code'])
        ->whereIn('purpose', ['email', 'password'])->name('profile.verification.code');
    Route::delete('/profile/change/{purpose}', [ProfileVerificationController::class, 'cancel'])
        ->whereIn('purpose', ['email', 'password'])->name('profile.verification.cancel');
});

Route::post('/profile/photo', [ProfilePhotoController::class, 'update'])
    ->middleware(['auth', 'role:store_owner,cashier', 'throttle:10,1'])
    ->name('profile.photo.update');

Route::delete('/profile/photo', [ProfilePhotoController::class, 'destroy'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('profile.photo.destroy');

Route::get('/profile/settings', [SettingsController::class, 'edit'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('profile.settings.edit');

Route::patch('/profile/settings', [SettingsController::class, 'update'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('profile.settings.update');

Route::post('/profile/settings/test-email', [SettingsController::class, 'testEmail'])
    ->middleware(['auth', 'role:store_owner', 'throttle:3,1,test-email:'])
    ->name('profile.settings.test-email');

Route::post('/profile/settings/backup', RecordsBackupController::class)
    ->middleware(['auth', 'role:store_owner', 'throttle:20,1'])
    ->name('profile.settings.backup');

Route::delete('/profile/sessions', [SettingsController::class, 'endOtherSessions'])
    ->middleware(['auth', 'role:store_owner,cashier', 'throttle:10,1'])
    ->name('profile.sessions.destroy');

Route::get('/categories', [CategoryController::class, 'index'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('categories.index');

Route::post('/categories', [CategoryController::class, 'store'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('categories.store');

Route::put('/categories/{category}', [CategoryController::class, 'update'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('categories.update');

Route::patch('/categories/{category}/status', [CategoryController::class, 'toggleStatus'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('categories.status');

Route::get('/products', [ProductController::class, 'index'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('products.index');

Route::get('/products/archive', [ProductController::class, 'archiveIndex'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('products.archive.index');

Route::get('/products/create', [ProductController::class, 'create'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('products.create');

Route::post('/products', [ProductController::class, 'store'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('products.store');

Route::get('/products/{product}/edit', [ProductController::class, 'edit'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('products.edit');

Route::put('/products/{product}', [ProductController::class, 'update'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('products.update');

Route::get('/products/{product}/adjust', [InventoryAdjustmentController::class, 'create'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('products.adjustments.create');

Route::post('/products/{product}/adjust', [InventoryAdjustmentController::class, 'store'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('products.adjustments.store');

Route::patch('/products/{product}/archive', [ProductController::class, 'archive'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('products.archive');

Route::patch('/products/{productId}/restore', [ProductController::class, 'restore'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('products.restore');

Route::delete('/products/{productId}/permanent', [ProductController::class, 'permanentDelete'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('products.permanent');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('dashboard');

Route::get('/reports', [ReportController::class, 'index'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('reports.index');

Route::get('/reports/sales/export', [ReportController::class, 'exportSales'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('reports.sales.export');

Route::get('/reports/inventory/export', [ReportController::class, 'exportInventory'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('reports.inventory.export');

Route::get('/assistant', [AssistantController::class, 'index'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('assistant.index');

Route::post('/assistant', [AssistantController::class, 'ask'])
    ->middleware(['auth', 'role:store_owner', 'throttle:assistant'])
    ->name('assistant.ask');

Route::get('/assistant/chats/{conversation}', [AssistantController::class, 'show'])
    ->middleware(['auth', 'role:store_owner'])
    ->whereNumber('conversation')
    ->name('assistant.chats.show');

Route::patch('/assistant/chats/{conversation}', [AssistantConversationController::class, 'update'])
    ->middleware(['auth', 'role:store_owner'])
    ->whereNumber('conversation')
    ->name('assistant.chats.update');

Route::post('/assistant/chats/{conversation}/title', [AssistantConversationController::class, 'title'])
    ->middleware(['auth', 'role:store_owner', 'throttle:20,1,chat-title:'])
    ->whereNumber('conversation')
    ->name('assistant.chats.title');

Route::delete('/assistant/chats/{conversation}', [AssistantConversationController::class, 'destroy'])
    ->middleware(['auth', 'role:store_owner'])
    ->whereNumber('conversation')
    ->name('assistant.chats.destroy');

Route::delete('/assistant/chats', [AssistantConversationController::class, 'clear'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('assistant.chats.clear');

Route::post('/assistant/saved-reports', [AssistantSavedReportController::class, 'store'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('assistant.saved-reports.store');

Route::delete('/assistant/saved-reports/{savedReport}', [AssistantSavedReportController::class, 'destroy'])
    ->middleware(['auth', 'role:store_owner'])
    ->whereNumber('savedReport')
    ->name('assistant.saved-reports.destroy');

Route::get('/assistant/sales-report.pdf', [ReportController::class, 'assistantSalesPdf'])
    ->middleware(['auth', 'role:store_owner', 'signed:relative'])
    ->name('assistant.sales.pdf');

Route::get('/assistant/store-overview.pdf', [ReportController::class, 'assistantStorePdf'])
    ->middleware(['auth', 'role:store_owner', 'signed:relative'])
    ->name('assistant.store.pdf');

Route::get('/assistant/report', [ReportController::class, 'assistantReport'])
    ->middleware(['auth', 'role:store_owner', 'signed:relative'])
    ->name('assistant.report');

Route::get('/assistant/custom-report', [ReportController::class, 'assistantCustomReport'])
    ->middleware(['auth', 'role:store_owner', 'signed:relative'])
    ->name('assistant.report.custom');

Route::get('/sales', [SalesTransactionController::class, 'index'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('sales');

Route::get('/sales/create', [SalesTransactionController::class, 'create'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('sales.create');

Route::post('/sales', [SalesTransactionController::class, 'store'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('sales.store');

Route::post('/sales/{transaction}/refunds', SaleRefundController::class)
    ->whereNumber('transaction')
    ->middleware(['auth', 'role:store_owner'])
    ->name('sales.refund');

Route::get('/receipt-generation/{transaction?}', [ReceiptController::class, 'index'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('receipts.index');

Route::get('/sales/{transaction}/receipt/download', [ReceiptController::class, 'download'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('receipts.download');

Route::get('/unpaid-transactions', [UnpaidPaymentController::class, 'index'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('unpaid.index');

Route::get('/unpaid-transactions/{transaction}/receipt', [UnpaidPaymentController::class, 'receipt'])
    ->whereNumber('transaction')
    ->middleware(['auth', 'role:store_owner'])
    ->name('unpaid.receipt');

Route::get('/unpaid-transactions/{transaction}/receipt.pdf', [UnpaidPaymentController::class, 'receiptPdf'])
    ->whereNumber('transaction')
    ->middleware(['auth', 'role:store_owner'])
    ->name('unpaid.receipt.pdf');

Route::get('/unpaid-transactions/create', [UnpaidPaymentController::class, 'create'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('unpaid.create');

Route::post('/unpaid-transactions', [UnpaidPaymentController::class, 'store'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('unpaid.store');

Route::patch('/unpaid-transactions/{unpaidPayment}/payment', [UnpaidPaymentController::class, 'updatePayment'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('unpaid.payment.update');

Route::patch('/unpaid-transactions/{transaction}/update', [UnpaidPaymentController::class, 'updateTransaction'])
    ->middleware(['auth', 'role:store_owner,cashier'])
    ->name('unpaid.transaction.update');

Route::patch('/unpaid-transactions/{transaction}/cancel', [UnpaidPaymentController::class, 'cancel'])
    ->whereNumber('transaction')
    ->middleware(['auth', 'role:store_owner'])
    ->name('unpaid.cancel');

Route::get('/cashiers', [CashierController::class, 'index'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('cashiers.index');

Route::get('/cashiers/create', [CashierController::class, 'create'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('cashiers.create');

Route::post('/cashiers', [CashierController::class, 'store'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('cashiers.store');

Route::get('/cashiers/{cashier}/edit', [CashierController::class, 'edit'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('cashiers.edit');

Route::get('/cashiers/{cashier}', [CashierController::class, 'show'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('cashiers.show');

Route::put('/cashiers/{cashier}', [CashierController::class, 'update'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('cashiers.update');

Route::patch('/cashiers/{cashier}/status', [CashierController::class, 'toggleStatus'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('cashiers.status');

Route::delete('/cashiers/{cashier}', [CashierController::class, 'destroy'])
    ->middleware(['auth', 'role:store_owner'])
    ->name('cashiers.destroy');
