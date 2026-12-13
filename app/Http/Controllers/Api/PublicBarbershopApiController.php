<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GoBarberShop;
use Illuminate\Http\JsonResponse;

class PublicBarbershopApiController extends Controller
{
    public function index(): JsonResponse
    {
        $barbershops = GoBarberShop::query()
            ->select([
                'go_barbershop_id',
                'location_id',
                'barbershop_name',
                'description',
                'photo',
                'open_time',
                'close_time',
            ])
            ->with('location:location_id,city,province')
            ->get()
            ->map(fn (GoBarberShop $barbershop): array => [
                'go_barbershop_id' => $barbershop->go_barbershop_id,
                'barbershop_name' => $barbershop->barbershop_name,
                'description' => $barbershop->description,
                'photo' => $barbershop->photo,
                'open_time' => $barbershop->open_time,
                'close_time' => $barbershop->close_time,
                'location' => [
                    'city' => $barbershop->location?->city,
                    'province' => $barbershop->location?->province,
                ],
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Daftar barbershop berhasil diambil.',
            'data' => $barbershops,
        ]);
    }
}
