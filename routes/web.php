<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DispatchController;
use App\Http\Controllers\DriverAuthController;
use App\Http\Controllers\DriverController;
use App\Http\Controllers\MessagingController;
use App\Http\Controllers\DispatchImportController;
use App\Http\Controllers\GoogleSheetsController;
use App\Http\Controllers\QuoteRequestController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\DriverPortalController;
use App\Http\Controllers\DriverLocationController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\PwaController;
use Illuminate\Support\Facades\Route;

Route::get('/service-worker.js', [PwaController::class, 'serviceWorker'])->name('pwa.service-worker');
Route::get('/', [SiteController::class, 'page'])->defaults('page', 'home')->name('home');
Route::get('/services', [SiteController::class, 'page'])->defaults('page', 'services')->name('services');
Route::get('/about', [SiteController::class, 'page'])->defaults('page', 'about')->name('about');
Route::get('/quote', [QuoteRequestController::class, 'create'])->name('quote.create');
Route::post('/quote', [QuoteRequestController::class, 'store'])->middleware('throttle:5,1')->name('quote.store');
Route::get('/contact', [SiteController::class, 'page'])->defaults('page', 'contact')->name('contact');

Route::middleware('guest')->prefix('driver')->name('driver.')->group(function () {
    Route::get('/login', [DriverAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [DriverAuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');
});

Route::middleware('guest')->prefix('dispatch')->name('dispatch.')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');
});

Route::middleware(['auth', 'role:admin,dispatcher'])->prefix('dispatch')->name('dispatch.')->group(function () {
    Route::get('/', [DispatchController::class, 'index'])->name('index');
    Route::get('/today', [DispatchController::class, 'today'])->name('today');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/tracking', [DriverLocationController::class, 'map'])->name('tracking');
    Route::get('/tracking/locations', [DriverLocationController::class, 'locations'])->name('tracking.locations');
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push.store');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');

    Route::get('/messages', [MessagingController::class, 'staffIndex'])->name('messages.index');
    Route::post('/messages', [MessagingController::class, 'start'])->name('messages.start');
    Route::post('/messages/bulk-archive', [MessagingController::class, 'bulkArchive'])->name('messages.bulk-archive');
    Route::post('/messages/bulk-restore', [MessagingController::class, 'bulkRestore'])->middleware('role:admin')->name('messages.bulk-restore');
    Route::get('/loads/{load}/message', [MessagingController::class, 'startForLoad'])->name('loads.message');
    Route::get('/messages/notifications/feed', [MessagingController::class, 'notifications'])->name('messages.notifications');
    Route::post('/messages/notifications/{notification}/read', [MessagingController::class, 'markNotificationRead'])->name('messages.notifications.read');
    Route::get('/messages/{conversation}', [MessagingController::class, 'staffShow'])->name('messages.show');
    Route::post('/messages/{conversation}', [MessagingController::class, 'send'])->middleware('throttle:60,1')->name('messages.send');
    Route::get('/messages/{conversation}/poll', [MessagingController::class, 'poll'])->name('messages.poll');
    Route::get('/messages/{conversation}/attachments/{message}', [MessagingController::class, 'attachment'])->name('messages.attachment');
    Route::get('/messages/{conversation}/attachments/{message}/download', [MessagingController::class, 'downloadAttachment'])->name('messages.attachment.download');
    Route::delete('/messages/{conversation}/messages/{message}', [MessagingController::class, 'destroyMessage'])->name('messages.destroy');
    Route::post('/messages/{conversation}/bulk-delete', [MessagingController::class, 'bulkDestroyMessages'])->name('messages.bulk-delete');

    Route::get('/loads/create', [DispatchController::class, 'create'])->name('loads.create');
    Route::post('/loads', [DispatchController::class, 'store'])->name('loads.store');
    Route::get('/loads/{load}/edit', [DispatchController::class, 'edit'])->name('loads.edit');
    Route::put('/loads/{load}', [DispatchController::class, 'update'])->name('loads.update');
    Route::patch('/loads/{load}/status', [DispatchController::class, 'updateStatus'])->name('loads.status');
    Route::patch('/loads/{load}/payment', [DispatchController::class, 'togglePaid'])->name('loads.payment');
    Route::post('/loads/{load}/copy', [DispatchController::class, 'copy'])->name('loads.copy');
    Route::delete('/loads/{load}', [DispatchController::class, 'destroy'])->name('loads.destroy');

    Route::post('/bulk/status', [DispatchController::class, 'bulkStatus'])->name('bulk.status');
    Route::post('/bulk/paid', [DispatchController::class, 'bulkPaid'])->name('bulk.paid');
    Route::post('/undo', [DispatchController::class, 'undo'])->name('undo');
    Route::get('/export.tsv', [DispatchController::class, 'exportTsv'])->name('export.tsv');
    Route::get('/export.csv', [DispatchController::class, 'exportCsv'])->name('export.csv');
    Route::get('/export.xlsx', [DispatchController::class, 'exportXlsx'])->name('export.xlsx');
});

Route::middleware(['auth', 'role:admin'])->prefix('dispatch')->name('dispatch.')->group(function () {
    Route::post('/bulk/delete', [DispatchController::class, 'bulkDelete'])->name('bulk.delete');
    Route::post('/clear-all', [DispatchController::class, 'clearAll'])->name('clear');

    Route::post('/import/paste', [DispatchImportController::class, 'paste'])->name('import.paste');
    Route::post('/import/file', [DispatchImportController::class, 'file'])->name('import.file');
    Route::post('/google/import', [GoogleSheetsController::class, 'import'])->name('google.import');
    Route::post('/google/export', [GoogleSheetsController::class, 'export'])->name('google.export');
    Route::get('/google/open', [GoogleSheetsController::class, 'open'])->name('google.open');

    Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
    Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
    Route::put('/staff/{user}', [StaffController::class, 'update'])->name('staff.update');
    Route::delete('/staff/{user}', [StaffController::class, 'destroy'])->name('staff.destroy');

    Route::get('/drivers', [DriverController::class, 'index'])->name('drivers.index');
    Route::post('/drivers', [DriverController::class, 'store'])->name('drivers.store');
    Route::put('/drivers/{driver}', [DriverController::class, 'update'])->name('drivers.update');
    Route::delete('/drivers/{driver}', [DriverController::class, 'destroy'])->name('drivers.destroy');
});



Route::middleware(['auth', 'role:driver'])->prefix('driver')->name('driver.')->group(function () {
    Route::get('/', fn () => redirect()->route('driver.dashboard'))->name('home');
    Route::get('/dashboard', [DriverPortalController::class, 'index'])->name('dashboard');
    Route::get('/loads/{load}', [DriverPortalController::class, 'show'])->name('loads.show');
    Route::post('/logout', [DriverAuthController::class, 'logout'])->name('logout');
    Route::post('/location/sharing', [DriverLocationController::class, 'enableSharing'])->name('location.sharing');
    Route::post('/location', [DriverLocationController::class, 'updateLocation'])->middleware('throttle:30,1')->name('location.update');
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push.store');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');
    Route::get('/messages', [MessagingController::class, 'driverIndex'])->name('messages.index');
    Route::get('/messages/notifications/feed', [MessagingController::class, 'notifications'])->name('messages.notifications');
    Route::post('/messages/notifications/{notification}/read', [MessagingController::class, 'markNotificationRead'])->name('messages.notifications.read');
    Route::get('/messages/{conversation}', [MessagingController::class, 'driverShow'])->name('messages.show');
    Route::post('/messages/{conversation}', [MessagingController::class, 'send'])->middleware('throttle:60,1')->name('messages.send');
    Route::get('/messages/{conversation}/poll', [MessagingController::class, 'poll'])->name('messages.poll');
    Route::get('/messages/{conversation}/attachments/{message}', [MessagingController::class, 'attachment'])->name('messages.attachment');
    Route::get('/messages/{conversation}/attachments/{message}/download', [MessagingController::class, 'downloadAttachment'])->name('messages.attachment.download');
    Route::delete('/messages/{conversation}/messages/{message}', [MessagingController::class, 'destroyMessage'])->name('messages.destroy');
    Route::post('/messages/{conversation}/bulk-delete', [MessagingController::class, 'bulkDestroyMessages'])->name('messages.bulk-delete');
});
