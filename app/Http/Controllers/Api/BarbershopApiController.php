<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GoBarberShop;
use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Controller API Barbershop untuk aplikasi Mobile GoBarber.
 *
 * Controller ini menangani:
 * 1. Membuat data barbershop.
 * 2. Mengambil daftar barbershop milik Owner.
 *
 * Seluruh proses menggunakan autentikasi Laravel Sanctum.
 */
class BarbershopApiController extends Controller
{
    /**
     * Membuat barbershop baru.
     *
     * Data yang diterima:
     * - barbershop_name
     * - description
     * - photo (opsional)
     * - city
     * - province
     * - open_time
     * - close_time
     *
     * Owner diambil dari akun yang sedang login,
     * bukan dari input yang dikirim Flutter.
     */
    public function store(Request $request): JsonResponse
    {
        // Memvalidasi seluruh data yang dikirim Flutter.
        $validated = $request->validate([
            'barbershop_name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'photo' => ['nullable', 'string'],
            'city' => ['required', 'string', 'max:255'],
            'province' => ['required', 'string', 'max:255'],
            'open_time' => ['required', 'date_format:H:i'],
            'close_time' => ['required', 'date_format:H:i'],
        ]);

        // Mengambil akun User yang sedang login.
        $user = $request->user();

        // Mengambil profil Owner berdasarkan relasi User.
        $owner = $user->owner;

        // Memastikan pengguna memiliki profil Owner.
        if (! $owner || ! $user->hasRole('owner')) {
            return response()->json([
                'success' => false,
                'message' => 'Akses hanya diperbolehkan untuk Owner.',
            ], 403);
        }

        /*
         * Menyimpan lokasi dan barbershop dalam satu transaksi.
         * Jika salah satu proses gagal, seluruh perubahan dibatalkan.
         */
        $barbershop = DB::transaction(function () use ($validated, $owner) {

            // Membuat data lokasi pada tabel locations.
            $location = Location::create([
                'city' => $validated['city'],
                'province' => $validated['province'],
            ]);

            // Membuat data barbershop milik Owner.
            $barbershop = GoBarberShop::create([
                'owner_id' => $owner->owner_id,
                'location_id' => $location->location_id,
                'barbershop_name' => $validated['barbershop_name'],
                'description' => $validated['description'] ?? null,
                'photo' => $validated['photo'] ?? null,
                'open_time' => $validated['open_time'],
                'close_time' => $validated['close_time'],
            ]);

            return $barbershop;
        });

        // Mengambil data lokasi untuk ditampilkan pada respons.
        $barbershop->load('location');

        // Mengirim respons bahwa barbershop berhasil dibuat.
        return response()->json([
            'success' => true,
            'message' => 'Barbershop berhasil ditambahkan.',
            'data' => $barbershop,
        ], 201);
    }

    /**
     * Mengambil seluruh barbershop milik Owner yang login.
     *
     * Data Owner lain tidak akan ditampilkan.
     */
    public function index(Request $request): JsonResponse
    {
        // Mengambil akun yang sedang login.
        $user = $request->user();

        // Mengambil profil Owner.
        $owner = $user->owner;

        // Memastikan akun memiliki akses Owner.
        if (! $owner || ! $user->hasRole('owner')) {
            return response()->json([
                'success' => false,
                'message' => 'Akses hanya diperbolehkan untuk Owner.',
            ], 403);
        }

        // Mengambil barbershop berdasarkan owner_id yang login.
        $barbershops = GoBarberShop::with('location')
            ->where('owner_id', $owner->owner_id)
            ->get();

        // Mengembalikan daftar barbershop dalam format JSON.
        return response()->json([
            'success' => true,
            'message' => 'Daftar barbershop berhasil diambil.',
            'data' => $barbershops,
        ]);
    }

    /**
     * Memperbarui informasi barbershop milik Owner.
     *
     * Owner hanya dapat memperbarui barbershop
     * yang terhubung dengan akun miliknya.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        // Mengambil akun Owner yang sedang login.
        $user = $request->user();

        // Mengambil profil Owner melalui relasi User.
        $owner = $user->owner;

        // Memastikan pengguna memiliki hak akses Owner.
        if (! $owner || ! $user->hasRole('owner')) {
            return response()->json([
                'success' => false,
                'message' => 'Akses hanya diperbolehkan untuk Owner.',
            ], 403);
        }

        // Memvalidasi data yang dikirim dari Flutter.
        $validated = $request->validate([
            'barbershop_name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'photo' => ['sometimes', 'nullable', 'string'],
            'city' => ['sometimes', 'required', 'string', 'max:255'],
            'province' => ['sometimes', 'required', 'string', 'max:255'],
            'open_time' => ['sometimes', 'required', 'date_format:H:i'],
            'close_time' => ['sometimes', 'required', 'date_format:H:i'],
        ]);

        /*
         * Mencari barbershop berdasarkan ID dan owner_id.
         * Pemeriksaan owner_id mencegah akses ke data Owner lain.
         */
        $barbershop = GoBarberShop::where(
            'owner_id',
            $owner->owner_id
        )->where(
            'go_barbershop_id',
            $id
        )->first();

        // Jika data tidak ditemukan, kembalikan HTTP 404.
        if (! $barbershop) {
            return response()->json([
                'success' => false,
                'message' => 'Barbershop tidak ditemukan.',
            ], 404);
        }

        // Memperbarui data dalam transaksi database.
        DB::transaction(function () use ($validated, $barbershop) {

            // Mengambil data yang berhubungan dengan lokasi.
            $locationData = [];

            if (array_key_exists('city', $validated)) {
                $locationData['city'] = $validated['city'];
            }

            if (array_key_exists('province', $validated)) {
                $locationData['province'] = $validated['province'];
            }

            // Memperbarui lokasi jika ada perubahan.
            if (! empty($locationData)) {
                if ($barbershop->location) {
                    $barbershop->location->update($locationData);
                } else {
                    $location = Location::create($locationData);

                    $barbershop->location_id = $location->location_id;
                }
            }

            // Mengambil data barbershop selain data lokasi.
            $shopData = collect($validated)->only([
                'barbershop_name',
                'description',
                'photo',
                'open_time',
                'close_time',
            ])->all();

            // Menyimpan perubahan informasi barbershop.
            $barbershop->fill($shopData);
            $barbershop->save();
        });

        // Memuat kembali relasi lokasi terbaru.
        $barbershop->load('location');

        // Mengirim respons JSON kepada Flutter.
        return response()->json([
            'success' => true,
            'message' => 'Barbershop berhasil diperbarui.',
            'data' => $barbershop,
        ]);
    }

    /**
     * Menghapus barbershop milik Owner menggunakan Soft Delete.
     *
     * Data barbershop tidak dihapus permanen dari database.
     * Kolom deleted_at akan diisi waktu penghapusan.
     *
     * Owner hanya dapat menghapus barbershop miliknya sendiri.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        // Mengambil akun User yang sedang login.
        $user = $request->user();

        // Mengambil profil Owner berdasarkan relasi User.
        $owner = $user->owner;

        // Memastikan pengguna memiliki hak akses Owner.
        if (! $owner || ! $user->hasRole('owner')) {
            return response()->json([
                'success' => false,
                'message' => 'Akses hanya diperbolehkan untuk Owner.',
            ], 403);
        }

        /*
         * Mencari barbershop berdasarkan ID dan owner_id.
         * Pemeriksaan ini mencegah Owner menghapus
         * barbershop milik Owner lainnya.
         */
        $barbershop = GoBarberShop::where(
            'owner_id',
            $owner->owner_id
        )->where(
            'go_barbershop_id',
            $id
        )->first();

        // Jika barbershop tidak ditemukan, kirim HTTP 404.
        if (! $barbershop) {
            return response()->json([
                'success' => false,
                'message' => 'Barbershop tidak ditemukan.',
            ], 404);
        }

        /*
         * Menonaktifkan barbershop menggunakan Soft Delete.
         * Data tetap tersimpan di database.
         */
        $barbershop->delete();

        // Mengirim respons keberhasilan kepada Flutter.
        return response()->json([
            'success' => true,
            'message' => 'Barbershop berhasil dihapus.',
        ], 200);
    }
}
