<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Owner;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthApiController extends Controller
{
    /**
     * Registrasi Owner melalui aplikasi Mobile.
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                'unique:users,email',
                'unique:owners,email',
            ],
            'password' => [
                'required',
                'string',
                'min:8',
            ],
        ]);

        // Membuat User, Admin, dan Owner dalam satu transaksi.
        [$user, $owner] = DB::transaction(function () use ($validated) {

            // 1. Membuat akun User.
            $user = User::create([
                'name' => null,
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => 'owner',
                'status' => 'active',
            ]);

            // 2. Membuat data Admin dengan role Owner.
            $admin = Admin::create([
                'user_id' => $user->user_id,
                'role' => 'owner',
            ]);

            // 3. Membuat profil Owner.
            $owner = Owner::create([
                'nama_owners' => null,
                'email' => $validated['email'],
                'phone' => null,
                'admin_id' => $admin->admin_id,
            ]);

            return [$user, $owner];
        });

        // Membuat token setelah transaksi berhasil.
        $token = $user->createToken('gobarber-mobile')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Registrasi Owner berhasil.',
            'data' => [
                'user' => [
                    'user_id' => $user->user_id,
                    'email' => $user->email,
                    'role' => 'owner',
                ],
                'owner' => [
                    'owner_id' => $owner->owner_id,
                    'nama_owners' => $owner->nama_owners,
                    'phone' => $owner->phone,
                ],
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ], 201);
    }

    /**
     * Login Owner melalui aplikasi Mobile.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => [
                'required',
                'email',
            ],
            'password' => [
                'required',
                'string',
            ],
        ]);

        $user = User::where('email', $validated['email'])->first();

        // Memeriksa akun dan password.
        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password tidak sesuai.',
            ], 401);
        }

        // Memeriksa status akun.
        if (! $user->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Akun tidak aktif.',
            ], 403);
        }

        // API Mobile ini khusus untuk Owner.
        if (! $user->hasRole('owner')) {
            return response()->json([
                'success' => false,
                'message' => 'Akun ini tidak memiliki akses Owner.',
            ], 403);
        }

        $owner = $user->owner;

        if (! $owner) {
            return response()->json([
                'success' => false,
                'message' => 'Profil Owner tidak ditemukan.',
            ], 403);
        }

        $token = $user->createToken('gobarber-mobile')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'user' => [
                    'user_id' => $user->user_id,
                    'email' => $user->email,
                    'role' => 'owner',
                ],
                'owner' => [
                    'owner_id' => $owner->owner_id,
                    'nama_owners' => $owner->nama_owners,
                    'phone' => $owner->phone,
                ],
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ]);
    }

    /**
     * Logout Owner dan mencabut token yang sedang digunakan.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }

    /**
     * Memperbarui profil Owner.
     *
     * Digunakan untuk melengkapi nama dan nomor telepon
     * setelah Owner berhasil melakukan registrasi dan login.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        // Memvalidasi data profil yang dikirim Flutter.
        $validated = $request->validate([
            'nama_owners' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
        ]);

        // Mengambil akun Owner yang sedang login.
        $user = $request->user();

        // Mengambil profil Owner berdasarkan relasi User.
        $owner = $user->owner;

        // Memastikan profil Owner tersedia.
        if (! $owner) {
            return response()->json([
                'success' => false,
                'message' => 'Profil Owner tidak ditemukan.',
            ], 404);
        }

        // Memperbarui nama dan nomor telepon Owner.
        $owner->update([
            'nama_owners' => $validated['nama_owners'],
            'phone' => $validated['phone'],
        ]);

        // Mengembalikan data profil yang sudah diperbarui.
        return response()->json([
            'success' => true,
            'message' => 'Profil Owner berhasil diperbarui.',
            'data' => [
                'owner_id' => $owner->owner_id,
                'nama_owners' => $owner->nama_owners,
                'phone' => $owner->phone,
            ],
        ]);
    }

    /**
     * Mengambil informasi akun yang sedang login.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $owner = $user->owner;

        return response()->json([
            'success' => true,
            'data' => [
                'user_id' => $user->user_id,
                'email' => $user->email,
                'role' => 'owner',
                'owner' => [
                    'owner_id' => $owner?->owner_id,
                    'nama_owners' => $owner?->nama_owners,
                    'phone' => $owner?->phone,
                ],
            ],
        ]);
    }
}
