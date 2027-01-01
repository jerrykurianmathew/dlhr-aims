<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventLogController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoicePaymentController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\RecurringExpenseController;
use App\Http\Controllers\AccountTransferController;
use App\Http\Controllers\AdvanceController;
use App\Http\Controllers\BookingCalendarController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ZohoReconcileController;
use App\Http\Controllers\ZohoSettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

// Signed public PDF links for WhatsApp sharing (no login required, protected by HMAC signature)
Route::get('invoices/{invoice}/pdf/public', [InvoiceController::class, 'downloadPublic'])
    ->middleware('signed')
    ->name('invoices.pdf.public');
Route::get('advances/{advance}/receipt/public', [AdvanceController::class, 'downloadReceiptPublic'])
    ->middleware('signed')
    ->name('advances.receipt.public');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Operational Write Routes (Admin & Manager only — CA is read-only)
    Route::middleware('role:admin,manager')->group(function () {
        // Invoices write
        Route::get('invoices/next-number', [InvoiceController::class, 'nextNumber'])->name('invoices.next-number');
        Route::post('invoices/bulk-delete', [InvoiceController::class, 'bulkDelete'])->name('invoices.bulk-delete');
        Route::get('invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
        Route::post('invoices', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
        Route::match(['put', 'patch'], 'invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
        Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
        Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
        Route::post('invoices/{invoice}/sync-zoho', [InvoiceController::class, 'syncZoho'])->name('invoices.sync-zoho');

        // Invoice payments write
        Route::post('invoices/{invoice}/payments', [InvoicePaymentController::class, 'store'])->name('invoices.payments.store');
        Route::delete('invoices/{invoice}/payments/{payment}', [InvoicePaymentController::class, 'destroy'])->name('invoices.payments.destroy');

        // Clients write
        Route::post('clients/bulk-delete', [ClientController::class, 'bulkDelete'])->name('clients.bulk-delete');
        Route::resource('clients', ClientController::class)->except(['index', 'show']);

        // Rooms write
        Route::post('rooms/bulk-delete', [RoomController::class, 'bulkDelete'])->name('rooms.bulk-delete');
        Route::resource('rooms', RoomController::class)->except(['index', 'show']);

        // Expenses write
        Route::post('expenses/bulk-delete', [ExpenseController::class, 'bulkDelete'])->name('expenses.bulk-delete');
        Route::post('expenses/bulk-category', [ExpenseController::class, 'bulkUpdateCategory'])->name('expenses.bulk-category');
        Route::post('expenses/{expense}/sync-zoho', [ExpenseController::class, 'syncZoho'])->name('expenses.sync-zoho');
        Route::resource('expenses', ExpenseController::class)->except(['index', 'show']);

        // Recurring Expenses
        Route::get('recurring-expenses', [RecurringExpenseController::class, 'index'])->name('recurring-expenses.index');
        Route::post('recurring-expenses', [RecurringExpenseController::class, 'store'])->name('recurring-expenses.store');
        Route::post('recurring-expenses/log-due', [RecurringExpenseController::class, 'logAllDue'])->name('recurring-expenses.log-due');
        Route::post('recurring-expenses/{recurringExpense}/log', [RecurringExpenseController::class, 'logNow'])->name('recurring-expenses.log');
        Route::delete('recurring-expenses/{recurringExpense}', [RecurringExpenseController::class, 'destroy'])->name('recurring-expenses.destroy');

        // Cash & Bank Contra Transfers write
        Route::post('account-transfers', [AccountTransferController::class, 'store'])->name('account-transfers.store');
        Route::delete('account-transfers/{accountTransfer}', [AccountTransferController::class, 'destroy'])->name('account-transfers.destroy');

        // Advances write
        Route::post('advances/bulk-delete', [AdvanceController::class, 'bulkDelete'])->name('advances.bulk-delete');
        Route::post('advances/{advance}/sync-zoho', [AdvanceController::class, 'syncZoho'])->name('advances.sync-zoho');
        Route::post('advances/{advance}/cancel', [AdvanceController::class, 'cancel'])->name('advances.cancel');
        Route::resource('advances', AdvanceController::class)->except(['index', 'show']);

        // Zoho bulk sync & manual invoice link
        Route::post('zoho/sync-pending', [ZohoReconcileController::class, 'syncPending'])->name('zoho.sync-pending');
        Route::post('zoho/clear-pre-cutoff', [ZohoReconcileController::class, 'clearPreCutoffErrors'])->name('zoho.clear-pre-cutoff');
        Route::post('zoho/invoices/{invoice}/clear-error', [ZohoReconcileController::class, 'clearInvoiceError'])->name('zoho.invoices.clear-error');
        Route::post('zoho/link-all-matched', [ZohoReconcileController::class, 'linkAllMatched'])->name('zoho.link-all-matched');
        Route::post('zoho/mark-applied', [ZohoReconcileController::class, 'markAppliedFromZoho'])->name('zoho.mark-applied');
        Route::post('zoho/invoices/{invoice}/link', [ZohoReconcileController::class, 'linkInvoice'])->name('zoho.invoices.link');
    });

    // Read-Only Operational Routes (Accessible by Admin, Manager, and CA)
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('invoices/{invoice}/download', [InvoiceController::class, 'download'])->name('invoices.download');
    Route::get('invoices/{invoice}/payments/{payment}/receipt', [InvoicePaymentController::class, 'downloadReceipt'])->name('invoices.payments.receipt');

    Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('advances', [AdvanceController::class, 'index'])->name('advances.index');
    Route::get('advances/{advance}/receipt', [AdvanceController::class, 'downloadReceipt'])->name('advances.receipt');
    Route::get('bookings/calendar', [BookingCalendarController::class, 'index'])->name('bookings.calendar');
    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('rooms', [RoomController::class, 'index'])->name('rooms.index');
    Route::get('account-transfers', [AccountTransferController::class, 'index'])->name('account-transfers.index');

    // Reports, Zoho Reconciliation & CA Exports (Admin & CA only — Manager has no access to reports/totals)
    Route::middleware('role:admin,ca')->group(function () {
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/export/{type}', [ReportController::class, 'exportCsv'])->name('reports.export');
        Route::get('reports/export-ca-pack', [ReportController::class, 'exportCaPack'])->name('reports.export-ca-pack');
        Route::get('zoho/reconcile', [ZohoReconcileController::class, 'index'])->name('zoho.reconcile');
    });

    // Settings & Profile
    Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
    Route::post('settings/profile', [SettingController::class, 'updateProfile'])->name('settings.profile');

    // Admin-Only System, Financial Masters & User Management Routes
    Route::middleware('role:admin')->group(function () {
        Route::post('settings/property', [SettingController::class, 'updatePropertySettings'])->name('settings.property');
        Route::post('settings/gst', [SettingController::class, 'storeGstRate'])->name('settings.gst');
        Route::delete('settings/gst/{gstRate}', [SettingController::class, 'destroyGstRate'])->name('settings.gst.destroy');
        Route::post('settings/expense-category', [SettingController::class, 'storeExpenseCategory'])->name('settings.expense-category');
        Route::patch('settings/expense-category/{category}', [SettingController::class, 'updateExpenseCategory'])->name('settings.expense-category.update');
        Route::delete('settings/expense-category/{category}', [SettingController::class, 'destroyExpenseCategory'])->name('settings.expense-category.destroy');
        Route::post('settings/account', [SettingController::class, 'storeAccount'])->name('settings.account');
        Route::patch('settings/account/{account}', [SettingController::class, 'updateAccount'])->name('settings.account.update');
        Route::delete('settings/account/{account}', [SettingController::class, 'destroyAccount'])->name('settings.account.destroy');
        Route::post('settings/period-lock', [SettingController::class, 'updatePeriodLock'])->name('settings.period-lock');

        // User Management
        Route::post('settings/users', [SettingController::class, 'storeUser'])->name('settings.users.store');
        Route::patch('settings/users/{user}', [SettingController::class, 'updateUser'])->name('settings.users.update');
        Route::delete('settings/users/{user}', [SettingController::class, 'destroyUser'])->name('settings.users.destroy');

        // Zoho Books Integration
        Route::post('settings/zoho', [ZohoSettingsController::class, 'saveSettings'])->name('settings.zoho.save');
        Route::get('settings/zoho/connect', [ZohoSettingsController::class, 'connect'])->name('settings.zoho.connect');
        Route::get('settings/zoho/callback', [ZohoSettingsController::class, 'callback'])->name('settings.zoho.callback');
        Route::post('settings/zoho/grant-token', [ZohoSettingsController::class, 'exchangeGrantToken'])->name('settings.zoho.grant-token');
        Route::post('settings/zoho/fetch-metadata', [ZohoSettingsController::class, 'fetchMetadata'])->name('settings.zoho.fetch-metadata');
        Route::post('settings/zoho/mappings', [ZohoSettingsController::class, 'saveMappings'])->name('settings.zoho.mappings');
        Route::post('settings/zoho/disconnect', [ZohoSettingsController::class, 'disconnect'])->name('settings.zoho.disconnect');

        // Event Logs
        Route::get('event-logs', [EventLogController::class, 'index'])->name('event-logs.index');
        Route::delete('event-logs', [EventLogController::class, 'clear'])->name('event-logs.clear');

        // Sanitized JSON Backup
        Route::get('settings/backup', [SettingController::class, 'downloadBackup'])->name('settings.backup');
    });
});

require __DIR__.'/auth.php';
