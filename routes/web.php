<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BarbershopQrScanController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\Owner\BarberController;
use App\Http\Controllers\Owner\BarberScheduleController;
use App\Http\Controllers\Owner\BarbershopController;
use App\Http\Controllers\Owner\BookingController as OwnerBookingController;
use App\Http\Controllers\Owner\OwnerBarbershopQrCodeController;
use App\Http\Controllers\Owner\OwnerSubscriptionController;
use App\Http\Controllers\Owner\ProfileController;
use App\Http\Controllers\Owner\ServiceController;
use App\Http\Controllers\OwnerDashboardController;
use App\Http\Controllers\ShopDetailController;
use App\Http\Controllers\ShopExploreController;
use App\Http\Middleware\EnsureClientOwner;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| HOME
|--------------------------------------------------------------------------
*/

Route::view('/', 'customer.home.index')
    ->name('home');

/*
|--------------------------------------------------------------------------
| AUTENTIKASI
|--------------------------------------------------------------------------
*/

Route::get('/login', [AuthController::class, 'showLogin'])
    ->name('login');

Route::post('/login', [AuthController::class, 'login'])
    ->name('login.process');

Route::get('/register', [AuthController::class, 'showRegister'])
    ->name('register');

Route::post('/register', [AuthController::class, 'register'])
    ->name('register.process');

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

/*
|--------------------------------------------------------------------------
| QR CODE BARBERSHOP
|--------------------------------------------------------------------------
*/

Route::get('/qr/{token}', BarbershopQrScanController::class)
    ->name('barbershops.qr.scan');

/*
|--------------------------------------------------------------------------
| JELAJAH DAN DETAIL BARBERSHOP
|--------------------------------------------------------------------------
*/

Route::get('/jelajah-barbershop', [ShopExploreController::class, 'index'])
    ->name('shops.explore');

Route::get('/barbershop/{shop}/detail', [ShopDetailController::class, 'show'])
    ->name('shops.show');

/*
|--------------------------------------------------------------------------
| BOOKING PELANGGAN
|--------------------------------------------------------------------------
*/

Route::middleware('active.shop')->group(function (): void {
    // Langkah 1: Pilih layanan
    Route::get('/booking/{shop}', [BookingController::class, 'services'])
        ->name('booking');

    Route::post('/booking/{shop}/layanan', [BookingController::class, 'storeServices'])
        ->name('booking.services.store');

    // Langkah 2: Pilih barber dan jadwal
    Route::get('/booking/{shop}/jadwal', [BookingController::class, 'schedule'])
        ->name('booking.schedule');

    Route::post('/booking/{shop}/jadwal', [BookingController::class, 'storeSchedule'])
        ->name('booking.schedule.store');

    // Langkah 3: Pembayaran
    Route::get('/booking/{shop}/pembayaran', [BookingController::class, 'payment'])
        ->name('booking.payment');

    Route::post('/booking/{shop}/pembayaran', [BookingController::class, 'confirmPayment'])
        ->name('booking.payment.confirm');

    // Simulasi pembayaran gagal
    Route::post('/booking/{shop}/pembayaran/gagal', [BookingController::class, 'paymentFailed'])
        ->name('booking.payment.failed');

    // Halaman booking berhasil
    Route::get('/booking/{shop}/berhasil', [BookingController::class, 'success'])
        ->name('booking.success');

    // Halaman booking gagal
    Route::get('/booking/{shop}/gagal', [BookingController::class, 'failed'])
        ->name('booking.failed');
});

// Cek reservasi dan pembatalan booking
Route::get('/cek-reservasi', [BookingController::class, 'reservationLookup'])
    ->name('booking.reservation');

Route::post('/cek-reservasi', [BookingController::class, 'lookupReservation'])
    ->middleware('throttle:10,1')
    ->name('booking.reservation.lookup');

Route::post('/cek-reservasi/batalkan', [BookingController::class, 'cancelReservation'])
    ->middleware('throttle:10,1')
    ->name('booking.reservation.cancel');

/*
|--------------------------------------------------------------------------
| DASHBOARD CLIENT
|--------------------------------------------------------------------------
*/

Route::get('/dashboard/{shop}', function (string $shop) {
    return 'Dashboard Client Barbershop: '.e($shop);
})
    ->middleware(['auth', EnsureClientOwner::class, 'active.owner'])
    ->name('dashboard');

/*
|--------------------------------------------------------------------------
| DASHBOARD OWNER
|--------------------------------------------------------------------------
*/

Route::get('/owner/dashboard', [OwnerDashboardController::class, 'index'])
    ->middleware(['auth', EnsureClientOwner::class, 'active.owner'])
    ->name('owner.dashboard');

/*
|--------------------------------------------------------------------------
| LANGGANAN OWNER
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', EnsureClientOwner::class])
    ->prefix('owner')
    ->name('owner.')
    ->group(function (): void {
        Route::get('/langganan', [OwnerSubscriptionController::class, 'show'])
            ->name('subscription');

        Route::post('/langganan', [OwnerSubscriptionController::class, 'store'])
            ->name('subscription.store');
    });

/*
|--------------------------------------------------------------------------
| FITUR OWNER
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', EnsureClientOwner::class, 'active.owner'])
    ->prefix('owner')
    ->name('owner.')
    ->group(function (): void {

        // Barbershop
        Route::get('/barbershop', [BarbershopController::class, 'index'])
            ->name('barbershop');

        Route::get('/barbershop/create', [BarbershopController::class, 'create'])
            ->name('barbershop.create');

        Route::post('/barbershop', [BarbershopController::class, 'store'])
            ->name('barbershop.store');

        Route::post(
            '/barbershop/{barbershop}/qr-code',
            [OwnerBarbershopQrCodeController::class, 'store']
        )->whereNumber('barbershop')
            ->name('barbershop.qr-code.store');

        Route::get('/barbershop/{id}/edit', [BarbershopController::class, 'edit'])
            ->name('barbershop.edit');

        Route::put('/barbershop/{id}', [BarbershopController::class, 'update'])
            ->name('barbershop.update');

        // Barber
        Route::get('/barber', [BarberController::class, 'index'])
            ->name('barber');

        Route::get('/barber/create', [BarberController::class, 'create'])
            ->name('barber.create');

        Route::post('/barber', [BarberController::class, 'store'])
            ->name('barber.store');

        Route::delete('/barber/{barber}', [BarberController::class, 'destroy'])
            ->name('barber.destroy');

        // Jadwal barber
        Route::get('/barber/{barber}/schedules', [
            BarberScheduleController::class,
            'index',
        ])->whereNumber('barber')
            ->name('barber.schedules.index');

        Route::get('/barber/{barber}/schedules/create', [
            BarberScheduleController::class,
            'create',
        ])->whereNumber('barber')
            ->name('barber.schedules.create');

        Route::post('/barber/{barber}/schedules', [
            BarberScheduleController::class,
            'store',
        ])->whereNumber('barber')
            ->name('barber.schedules.store');

        Route::get('/barber/{barber}/schedules/{schedule}/edit', [
            BarberScheduleController::class,
            'edit',
        ])->whereNumber(['barber', 'schedule'])
            ->name('barber.schedules.edit');

        Route::put('/barber/{barber}/schedules/{schedule}', [
            BarberScheduleController::class,
            'update',
        ])->whereNumber(['barber', 'schedule'])
            ->name('barber.schedules.update');

        Route::delete('/barber/{barber}/schedules/{schedule}', [
            BarberScheduleController::class,
            'destroy',
        ])->whereNumber(['barber', 'schedule'])
            ->name('barber.schedules.destroy');

        // Service
        Route::get('/service', [ServiceController::class, 'index'])
            ->name('service');

        Route::get('/service/create', [ServiceController::class, 'create'])
            ->name('service.create');

        Route::post('/service', [ServiceController::class, 'store'])
            ->name('service.store');

        Route::delete('/service/{id}', [ServiceController::class, 'destroy'])
            ->name('service.destroy');

        // Booking owner
        Route::get('/booking', [OwnerBookingController::class, 'index'])
            ->name('booking');

        Route::patch('/booking/{bookingId}/status', [
            OwnerBookingController::class,
            'updateStatus',
        ])->whereNumber('bookingId')
            ->name('booking.status.update');

        // Profil owner
        Route::get('/profil', [ProfileController::class, 'edit'])
            ->name('profil');

        Route::put('/profil', [ProfileController::class, 'update'])
            ->name('profil.update');
    });
