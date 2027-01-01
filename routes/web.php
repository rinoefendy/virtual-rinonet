<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Ops\AttendanceController;
use App\Http\Controllers\Ops\InventoryController;
use App\Http\Controllers\Ops\LocationController;
use App\Http\Controllers\Ops\LogbookController;
use App\Http\Controllers\Ops\OrganizationController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('ops.home'));

Route::get('/login', [AuthController::class, 'login'])->name('login');
Route::post('/login', [AuthController::class, 'doLogin'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/auth/impersonate', [AuthController::class, 'impersonate'])->name('impersonate.consume');
Route::middleware('auth')->post('/auth/impersonate/extend', [AuthController::class, 'extendImpersonation'])->name('impersonate.extend');
Route::middleware('auth')->post('/auth/change-password', [AuthController::class, 'changePassword'])->name('auth.change_password');

Route::middleware('auth')->prefix('ops')->name('ops.')->group(function () {
    Route::get('/home', [AttendanceController::class, 'home'])->name('home');
    Route::post('/announcements/{id}/read', [AttendanceController::class, 'markAnnouncementRead'])->name('announcements.read');
    Route::get('/media/{type}/{id}', [AttendanceController::class, 'media'])->whereIn('type', ['attendance', 'worklog', 'invoice'])->name('media');

    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance');
    Route::post('/attendance/clock-in', [AttendanceController::class, 'clockIn'])->name('attendance.clock_in');
    Route::post('/attendance/clock-out', [AttendanceController::class, 'clockOut'])->name('attendance.clock_out');
    Route::post('/attendance/manual', [AttendanceController::class, 'manualCorrection'])->name('attendance.manual');

    Route::get('/leaves', [AttendanceController::class, 'leaves'])->name('leaves');
    Route::post('/leaves', [AttendanceController::class, 'storeLeave'])->name('leaves.store');
    Route::post('/leaves/{id}/status', [AttendanceController::class, 'updateLeaveStatus'])->name('leaves.status');
    Route::delete('/leaves/{id}', [AttendanceController::class, 'cancelLeave'])->name('leaves.cancel');

    Route::get('/logbook', [LogbookController::class, 'index'])->name('logbook');
    Route::post('/logbook', [LogbookController::class, 'store'])->name('logbook.store');
    Route::post('/logbook/{id}/arrive', [LogbookController::class, 'arrive'])->name('logbook.arrive');
    Route::post('/logbook/{id}/cancel-arrive', [LogbookController::class, 'cancelArrive'])->name('logbook.cancel_arrive');
    Route::post('/logbook/{id}/complete', [LogbookController::class, 'complete'])->name('logbook.complete');
    Route::post('/logbook/{id}/modem-visit', [LogbookController::class, 'modemVisit'])->name('logbook.modem_visit');
    Route::post('/logbook/{id}/modem-review', [LogbookController::class, 'modemReview'])->name('logbook.modem_review');
    Route::get('/logbook/customer-history', [LogbookController::class, 'customerHistory'])->name('logbook.customer_history');
    Route::get('/logbook/customer-lookup', [LogbookController::class, 'customerLookup'])->name('logbook.customer_lookup');
    Route::get('/logbook/active-tasks', [LogbookController::class, 'activeTasks'])->name('logbook.active_tasks');
    Route::get('/logbook/{id}/chat-photo/{slot}', [LogbookController::class, 'chatPhoto'])->whereIn('slot', ['0', '1'])->name('logbook.chat_photo');
    Route::put('/logbook/{id}', [LogbookController::class, 'update'])->name('logbook.update');
    Route::delete('/logbook/{id}', [LogbookController::class, 'destroy'])->name('logbook.destroy');

    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory');
    Route::post('/inventory/items', [InventoryController::class, 'storeItem'])->name('inventory.items.store');
    Route::post('/inventory/racks', [InventoryController::class, 'storeRack'])->name('inventory.racks.store');
    Route::post('/inventory/stock-in', [InventoryController::class, 'stockIn'])->name('inventory.stock_in');
    Route::post('/inventory/invoices/{id}/verify', [InventoryController::class, 'verifyInvoice'])->name('inventory.invoices.verify');
    Route::post('/inventory/serah-tas', [InventoryController::class, 'serahTas'])->name('inventory.serah_tas');
    Route::post('/inventory/requests', [InventoryController::class, 'storeRequest'])->name('inventory.requests.store');
    Route::post('/inventory/requests/{id}/process', [InventoryController::class, 'processRequest'])->name('inventory.requests.process');
    Route::post('/inventory/barcode/scan', [InventoryController::class, 'scanBarcode'])->name('inventory.barcode.scan');
    Route::get('/inventory/barcode/print', [InventoryController::class, 'printBarcodes'])->name('inventory.barcode.print');

    Route::get('/team', [OrganizationController::class, 'index'])->name('team');
    Route::post('/team/employees', [OrganizationController::class, 'storeEmployee'])->name('team.employees.store');
    Route::post('/team/employees/{id}/toggle', [OrganizationController::class, 'toggleEmployeeStatus'])->name('team.employees.toggle');
    Route::post('/team/employees/{id}/nickname', [OrganizationController::class, 'updateEmployeeNickname'])->name('team.employees.nickname');
    Route::post('/team/areas', [OrganizationController::class, 'storeArea'])->name('team.areas.store');
    Route::delete('/team/areas/{id}', [OrganizationController::class, 'destroyArea'])->name('team.areas.destroy');
    Route::post('/team/divisi', [OrganizationController::class, 'storeDivisi'])->name('team.divisi.store');
    Route::post('/team/settings', [OrganizationController::class, 'saveSettings'])->name('team.settings.save');
    Route::post('/team/announcements', [OrganizationController::class, 'storeAnnouncement'])->name('team.announcements.store');
    Route::post('/team/announcements/{id}/toggle', [OrganizationController::class, 'toggleAnnouncement'])->name('team.announcements.toggle');
    Route::post('/team/sync-legacy', [OrganizationController::class, 'syncLegacy'])->name('team.sync_legacy');

    // Pemantauan Lokasi Tim ON/OFF Berdurasi Hari (khusus Owner & Finance Triyas)
    Route::get('/location', [LocationController::class, 'index'])->name('location');
    Route::get('/location/feed', [LocationController::class, 'feed'])->name('location.feed');
    Route::post('/location/toggle/{employeeId}', [LocationController::class, 'toggle'])->name('location.toggle');
    Route::get('/location/timeline/{employeeId}', [LocationController::class, 'timeline'])->name('location.timeline');
    Route::get('/location/check', [LocationController::class, 'check'])->middleware('throttle:30,1')->name('location.check');
    Route::post('/location/report', [LocationController::class, 'report'])->middleware('throttle:30,1')->name('location.report');
});
