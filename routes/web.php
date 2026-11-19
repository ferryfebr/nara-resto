<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PrinterController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\ShiftController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/', fn () => redirect()->route(Auth::user()->isOwner() ? 'dashboard' : 'pos.index'))->name('home');

    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::post('/pos/order', [PosController::class, 'store'])->name('pos.order');

    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/completed', [OrderController::class, 'completed'])->name('orders.completed');
    Route::get('/orders/completed/export', [OrderController::class, 'export'])->name('orders.export');
    Route::post('/orders/{order}/pay', [OrderController::class, 'pay'])->name('orders.pay');
    Route::post('/orders/{order}/void', [OrderController::class, 'void'])->name('orders.void');
    Route::post('/orders/{order}/reprint', [OrderController::class, 'reprint'])->name('orders.reprint');

    Route::get('/reservasi', [ReservationController::class, 'index'])->name('reservations.index');
    Route::post('/reservasi', [ReservationController::class, 'store'])->name('reservations.store');
    Route::post('/reservasi/{reservation}/status', [ReservationController::class, 'updateStatus'])->name('reservations.status');
    Route::delete('/reservasi/{reservation}', [ReservationController::class, 'destroy'])->name('reservations.destroy');

    Route::get('/shift', [ShiftController::class, 'index'])->name('shift.index');
    Route::post('/shift/open', [ShiftController::class, 'open'])->name('shift.open');
    Route::post('/shift/close', [ShiftController::class, 'close'])->name('shift.close');

    Route::post('/menu/{item}/toggle', [MenuController::class, 'toggle'])->name('menu.toggle');

    Route::middleware('role:owner')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('/log-aktivitas', [ActivityLogController::class, 'index'])->name('activity.index');

        Route::get('/menu', [MenuController::class, 'index'])->name('menu.index');
        Route::post('/menu/category', [MenuController::class, 'storeCategory'])->name('menu.category');
        Route::post('/menu/item', [MenuController::class, 'storeItem'])->name('menu.item');
        Route::put('/menu/{item}', [MenuController::class, 'update'])->name('menu.update');
        Route::delete('/menu/{item}', [MenuController::class, 'destroy'])->name('menu.destroy');

        Route::get('/printers', [PrinterController::class, 'index'])->name('printers.index');
        Route::post('/printers/category/{category}', [PrinterController::class, 'updateCategory'])->name('printers.category');
        Route::post('/printers/{printer}/test', [PrinterController::class, 'testPrint'])->name('printers.test');
    });
});
