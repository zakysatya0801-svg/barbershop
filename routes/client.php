<?php

use App\Http\Middleware\EnsureClientOwner;
use App\Models\GoBarberShop;
use App\Models\Owner;
use App\Support\Tenancy\TenantContext;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// Dashboard utama untuk Owner yang sudah login.
Route::get('/client/dashboard', function () {
    // Mengambil pengguna yang sedang login.
    $user = request()->user();

    // Mengambil data admin yang terhubung dengan pengguna.
    $admin = $user?->admin;

    // Memastikan pengguna memiliki role Owner.
    abort_if(
        ! $admin || $admin->role !== 'owner',
        403,
        'Akses ditolak.'
    );

    // Mengambil profil Owner berdasarkan admin yang login.
    $owner = Owner::where('admin_id', $admin->admin_id)->first();

    // Memastikan profil Owner tersedia.
    abort_if(! $owner, 403, 'Profil Owner tidak ditemukan.');

    // Mengambil seluruh barbershop milik Owner.
    $barbershops = $owner->goBarberShops()
        ->with('activeToken')
        ->get();
    /** @var FilesystemAdapter $publicDisk */
    $publicDisk = Storage::disk('public');
    $barbershops->each(function (GoBarberShop $barbershop) use ($publicDisk): void {
        $qrImagePath = $barbershop->activeToken?->qrImagePath();
        $qrImageAvailable = $qrImagePath !== null
            && $publicDisk->exists($qrImagePath);

        $barbershop->setAttribute(
            'qr_image_url',
            $qrImageAvailable ? $publicDisk->url($qrImagePath) : null
        );
    });

    // Menampilkan dashboard Owner.
    return view(
        'base-client.dashboard',
        [
            'owner' => $owner,
            'barbershops' => $barbershops,
            'totalBarbershops' => $barbershops->count(),
            'activeSubscription' => $owner->subscriptions()
                ->activeAt(now())
                ->latest('ends_at')
                ->first(),
        ]
    );
})
    // Membatasi dashboard untuk pengguna login dengan role Owner.
    ->middleware([
        'auth',
        EnsureClientOwner::class,
        'active.owner',
    ])
    ->name('client.dashboard');

// Dashboard untuk satu barbershop tertentu.
Route::get(
    '/client/barbershops/{barbershop}/dashboard',
    function (GoBarberShop $barbershop) {
        // Mengambil konteks barbershop yang divalidasi middleware.
        $context = app(TenantContext::class);

        // Mengembalikan informasi untuk pengujian middleware.
        return response()->json([
            'message' => 'Konteks barbershop berhasil diakses.',
            'barbershop_id' => $context->id(),
            'barbershop_name' => $barbershop->barbershop_name,
        ]);
    }
)
    // Memeriksa login dan kepemilikan barbershop.
    ->middleware(['auth', EnsureClientOwner::class, 'active.owner', 'tenant'])
    ->whereNumber('barbershop')
    ->name('client.barbershops.dashboard');
