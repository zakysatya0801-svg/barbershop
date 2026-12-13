<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Barber;
use App\Models\GoBarberShop;
use App\Models\Service;
use App\Modules\Catalog\Services\PublicCatalogQuery;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicBarbershopCatalogApiController extends Controller
{
    public function services(
        int $barbershopId,
        PublicCatalogQuery $catalogQuery
    ): JsonResponse {
        $barbershop = GoBarberShop::query()->findOrFail($barbershopId);

        $services = $catalogQuery->servicesForBarbershop($barbershop)
            ->where('is_available', true)
            ->map(fn (Service $service): array => [
                'service_id' => $service->service_id,
                'service_name' => $service->service_name,
                'photo' => $service->photo,
                'price' => $service->price,
                'duration' => $service->duration,
                'is_available' => $service->is_available,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar layanan berhasil diambil.',
            'data' => $services,
        ]);
    }

    public function barbers(
        int $barbershopId,
        PublicCatalogQuery $catalogQuery
    ): JsonResponse {
        $barbershop = GoBarberShop::query()->findOrFail($barbershopId);

        $barbers = $catalogQuery->barbersForBarbershop($barbershop)
            ->map(fn (Barber $barber): array => [
                'barber_id' => $barber->barber_id,
                'barber_name' => $barber->barber_name,
                'specialty' => $barber->specialty,
                'photo' => $barber->photo,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar barber berhasil diambil.',
            'data' => $barbers,
        ]);
    }

    public function schedule(
        Request $request,
        int $barbershopId,
        int $barberId
    ): JsonResponse {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $barbershop = GoBarberShop::query()->findOrFail($barbershopId);

        Barber::query()
            ->withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $barbershop->go_barbershop_id)
            ->findOrFail($barberId);

        $day = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ][Carbon::parse(
            $validated['date'],
            config('app.timezone')
        )->isoWeekday()];

        $schedules = DB::table('barber_schedules')
            ->where('barber_id', $barberId)
            ->where('day', $day)
            ->where('status', true)
            ->orderBy('start_time')
            ->get(['start_time', 'end_time'])
            ->map(fn (object $schedule): array => [
                'start_time' => $schedule->start_time,
                'end_time' => $schedule->end_time,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Jadwal barber berhasil diambil.',
            'data' => [
                'date' => $validated['date'],
                'day' => $day,
                'intervals' => $schedules,
            ],
        ]);
    }
}
