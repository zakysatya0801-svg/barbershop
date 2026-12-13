<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\GoBarberShop;
use App\Models\Owner;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Resolusi identitas Owner dari autentikasi Sanctum.
 *
 * Identitas Owner selalu ditentukan dari user yang sedang login,
 * tidak pernah dari owner_id/user_id yang dikirim client.
 */
trait ResolvesApiOwner
{
    protected function requireApiOwner(Request $request): Owner
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->hasRole('owner') || ! $user->owner) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Akses hanya diperbolehkan untuk Owner.',
                'data' => null,
            ], 403));
        }

        return $user->owner;
    }

    protected function findOwnedBarbershop(Owner $owner, int $barbershopId): ?GoBarberShop
    {
        return GoBarberShop::query()
            ->where('owner_id', $owner->owner_id)
            ->whereKey($barbershopId)
            ->first();
    }

    protected function ownedBarbershopNotFound(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Barbershop tidak ditemukan atau bukan milik Anda.',
            'data' => null,
        ], 404);
    }

    protected function resourceNotFound(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => null,
        ], 404);
    }
}
