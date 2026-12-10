<?php

use App\Http\Controllers\Admin\OwnerSubscriptionController;
use App\Modules\Admin\Http\Controllers\AdminBarbershopQrCodeController;
use App\Modules\Admin\Http\Controllers\AdminCommissionController;
use App\Modules\Admin\Http\Controllers\AdminDashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', AdminDashboardController::class)->name('dashboard');

Route::post(
    '/barbershops/{barbershop}/commission-schemes',
    [AdminCommissionController::class, 'store']
)->name('barbershops.commission-schemes.store');

Route::post(
    '/barbershops/{barbershop}/qr-code',
    [AdminBarbershopQrCodeController::class, 'store']
)->name('barbershops.qr-code.store');

Route::get('/subscriptions', [OwnerSubscriptionController::class, 'index'])
    ->name('subscriptions.index');

Route::post('/subscriptions/qris', [OwnerSubscriptionController::class, 'updateQris'])
    ->name('subscriptions.qris.update');

Route::get(
    '/subscriptions/{ownerSubscription}/proof',
    [OwnerSubscriptionController::class, 'proof']
)->whereNumber('ownerSubscription')
    ->name('subscriptions.proof');

Route::post(
    '/subscriptions/{ownerSubscription}/approve',
    [OwnerSubscriptionController::class, 'approve']
)->whereNumber('ownerSubscription')
    ->name('subscriptions.approve');

Route::post(
    '/subscriptions/{ownerSubscription}/reject',
    [OwnerSubscriptionController::class, 'reject']
)->whereNumber('ownerSubscription')
    ->name('subscriptions.reject');
