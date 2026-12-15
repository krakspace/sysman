<?php

use App\Http\Controllers\Sop\SopNotificationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web')->prefix('notifikasi/sop')->name('sop.notifications.')
    ->controller(SopNotificationController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/toast', 'claim')->name('toasts');
        Route::get('/{notification}/buka', 'openDocument')->whereNumber('notification')->name('document');
        Route::patch('/{notification}/baca', 'markRead')->whereNumber('notification')->name('read');
    });
