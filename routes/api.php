
<?php

use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\BarbershopApiController;
use App\Http\Controllers\Api\OwnerBarberApiController;
use App\Http\Controllers\Api\OwnerBarberScheduleApiController;
use App\Http\Controllers\Api\OwnerBookingApiController;
use App\Http\Controllers\Api\OwnerServiceApiController;
use App\Http\Controllers\Api\PublicBarbershopApiController;
use App\Http\Controllers\Api\PublicBarbershopCatalogApiController;
use App\Http\Controllers\Api\PublicBookingApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// ==========================================
// API AUTENTIKASI OWNER MOBILE
// ==========================================

Route::prefix('auth')
    ->controller(AuthApiController::class)
    ->group(function () {

        // Registrasi dan login Owner.
        Route::post('/register', 'register');
        Route::post('/login', 'login');

        // Endpoint yang membutuhkan token Sanctum.
        Route::middleware('auth:sanctum')->group(function () {

            // Logout Owner.
            Route::post('/logout', 'logout');

            // Mengambil profil Owner.
            Route::get('/me', 'me');

            // Memperbarui profil Owner.
            Route::put('/profile', 'updateProfile');
        });
    });

// ==========================================
// API BARBERSHOP OWNER
// ==========================================

Route::get('/barbershops', [PublicBarbershopApiController::class, 'index']);

Route::get(
    '/barbershops/{barbershopId}/services',
    [PublicBarbershopCatalogApiController::class, 'services']
)->whereNumber('barbershopId');

Route::get(
    '/barbershops/{barbershopId}/barbers',
    [PublicBarbershopCatalogApiController::class, 'barbers']
)->whereNumber('barbershopId');

Route::get(
    '/barbershops/{barbershopId}/barbers/{barberId}/schedule',
    [PublicBarbershopCatalogApiController::class, 'schedule']
)->whereNumber('barbershopId')
    ->whereNumber('barberId');

Route::get(
    '/barbershops/{barbershopId}/barbers/{barberId}/availability',
    [PublicBookingApiController::class, 'availability']
)->whereNumber('barbershopId')
    ->whereNumber('barberId');

Route::post(
    '/barbershops/{barbershopId}/bookings',
    [PublicBookingApiController::class, 'store']
)->whereNumber('barbershopId');

Route::get(
    '/bookings/{bookingId}/status',
    [PublicBookingApiController::class, 'status']
)->whereNumber('bookingId');

Route::middleware('auth:sanctum')
    ->prefix('owner/barbershops')
    ->controller(BarbershopApiController::class)
    ->group(function () {

        // CREATE: Menambahkan barbershop.
        Route::post('/', 'store');

        // READ: Mengambil daftar barbershop.
        Route::get('/', 'index');

        // UPDATE: Memperbarui barbershop.
        Route::put('/{id}', 'update');
        // DELETE: Menghapus barbershop menggunakan Soft Delete.
        Route::delete('/{id}', 'destroy');
    });

// ==========================================
// API LAYANAN OWNER
// ==========================================

Route::middleware('auth:sanctum')
    ->prefix('owner/barbershops/{barbershopId}/services')
    ->controller(OwnerServiceApiController::class)
    ->group(function () {
        Route::get('/', 'index')->whereNumber('barbershopId');
        Route::post('/', 'store')->whereNumber('barbershopId');
        Route::put('/{serviceId}', 'update')
            ->whereNumber('barbershopId')
            ->whereNumber('serviceId');
        Route::delete('/{serviceId}', 'destroy')
            ->whereNumber('barbershopId')
            ->whereNumber('serviceId');
    });

// ==========================================
// API BARBER OWNER
// ==========================================

Route::middleware('auth:sanctum')
    ->prefix('owner/barbershops/{barbershopId}/barbers')
    ->controller(OwnerBarberApiController::class)
    ->group(function () {
        Route::get('/', 'index')->whereNumber('barbershopId');
        Route::post('/', 'store')->whereNumber('barbershopId');
        Route::put('/{barberId}', 'update')
            ->whereNumber('barbershopId')
            ->whereNumber('barberId');
        Route::delete('/{barberId}', 'destroy')
            ->whereNumber('barbershopId')
            ->whereNumber('barberId');
    });

// ==========================================
// API JADWAL BARBER OWNER
// ==========================================

Route::middleware('auth:sanctum')
    ->prefix('owner/barbershops/{barbershopId}/barbers/{barberId}/schedules')
    ->controller(OwnerBarberScheduleApiController::class)
    ->group(function () {
        Route::get('/', 'index')
            ->whereNumber('barbershopId')
            ->whereNumber('barberId');
        Route::post('/', 'store')
            ->whereNumber('barbershopId')
            ->whereNumber('barberId');
        Route::put('/{scheduleId}', 'update')
            ->whereNumber('barbershopId')
            ->whereNumber('barberId')
            ->whereNumber('scheduleId');
        Route::delete('/{scheduleId}', 'destroy')
            ->whereNumber('barbershopId')
            ->whereNumber('barberId')
            ->whereNumber('scheduleId');
    });

// ==========================================
// API RESERVASI OWNER
// ==========================================

Route::middleware('auth:sanctum')
    ->prefix('owner/bookings')
    ->controller(OwnerBookingApiController::class)
    ->group(function () {
        Route::get('/', 'index');
        Route::get('/{bookingId}', 'show')->whereNumber('bookingId');
        Route::patch('/{bookingId}/status', 'updateStatus')->whereNumber('bookingId');
    });

// ==========================================
// API BAWAAN LARAVEL
// ==========================================

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
