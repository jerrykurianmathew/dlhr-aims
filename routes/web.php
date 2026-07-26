<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

// Temporary route to migrate and seed the database on Bluehost
Route::get('/setup-database', function() {
    try {
        \Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true, '--seed' => true]);
        return 'Database Migrated and Seeded successfully! You can now log in with admin@dlhr.com / password';
    } catch (\Exception $e) {
        return 'Error: ' . $e->getMessage();
    }
});

Route::get('/dashboard', [App\Http\Controllers\DashboardController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/invoices/{invoice}/download', [App\Http\Controllers\InvoiceController::class, 'download'])->name('invoices.download');
    Route::post('invoices/bulk-delete', [App\Http\Controllers\InvoiceController::class, 'bulkDelete'])->name('invoices.bulk-delete');
    Route::resource('invoices', App\Http\Controllers\InvoiceController::class);
    
    Route::post('clients/bulk-delete', [App\Http\Controllers\ClientController::class, 'bulkDelete'])->name('clients.bulk-delete');
    Route::resource('clients', App\Http\Controllers\ClientController::class);
    
    Route::post('rooms/bulk-delete', [App\Http\Controllers\RoomController::class, 'bulkDelete'])->name('rooms.bulk-delete');
    Route::resource('rooms', App\Http\Controllers\RoomController::class);
    
    Route::post('expenses/bulk-delete', [App\Http\Controllers\ExpenseController::class, 'bulkDelete'])->name('expenses.bulk-delete');
    Route::resource('expenses', App\Http\Controllers\ExpenseController::class);
    
    Route::post('advances/bulk-delete', [App\Http\Controllers\AdvanceController::class, 'bulkDelete'])->name('advances.bulk-delete');
    Route::resource('advances', App\Http\Controllers\AdvanceController::class);
    Route::get('reports', [App\Http\Controllers\ReportController::class, 'index'])->name('reports.index');

    Route::get('settings', [App\Http\Controllers\SettingController::class, 'index'])->name('settings.index');
    Route::post('settings/property', [App\Http\Controllers\SettingController::class, 'updatePropertySettings'])->name('settings.property');
    Route::post('settings/profile', [App\Http\Controllers\SettingController::class, 'updateProfile'])->name('settings.profile');
    Route::post('settings/gst', [App\Http\Controllers\SettingController::class, 'storeGstRate'])->name('settings.gst');
    Route::delete('settings/gst/{gstRate}', [App\Http\Controllers\SettingController::class, 'destroyGstRate'])->name('settings.gst.destroy');
    Route::post('settings/expense-category', [App\Http\Controllers\SettingController::class, 'storeExpenseCategory'])->name('settings.expense-category');
    Route::delete('settings/expense-category/{category}', [App\Http\Controllers\SettingController::class, 'destroyExpenseCategory'])->name('settings.expense-category.destroy');
    Route::post('settings/account', [App\Http\Controllers\SettingController::class, 'storeAccount'])->name('settings.account');
    Route::delete('settings/account/{account}', [App\Http\Controllers\SettingController::class, 'destroyAccount'])->name('settings.account.destroy');
});

require __DIR__.'/auth.php';
