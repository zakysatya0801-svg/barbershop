<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ResolvesApiOwner;
use App\Http\Controllers\Controller;
use App\Models\Barber;
use App\Models\BarberSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OwnerBarberScheduleApiController extends Controller
{
    use ResolvesApiOwner;

    private const DAYS = [
        'Senin',
        'Selasa',
        'Rabu',
        'Kamis',
        'Jumat',
        'Sabtu',
        'Minggu',
    ];

    private const VALIDATION_MESSAGES = [
        'day.in' => 'Pilih hari kerja yang tersedia.',
        'start_time.date_format' => 'Format jam mulai harus HH:MM.',
        'end_time.date_format' => 'Format jam selesai harus HH:MM.',
        'end_time.after' => 'Jam selesai harus lebih besar daripada jam mulai.',
        'status.boolean' => 'Pilih status jadwal yang valid.',
    ];

    public function index(Request $request, int $barbershopId, int $barberId): JsonResponse
    {
        $barberOrResponse = $this->resolveOwnedBarber($request, $barbershopId, $barberId);

        if ($barberOrResponse instanceof JsonResponse) {
            return $barberOrResponse;
        }

        $schedules = $barberOrResponse->schedules()
            ->orderBy('day')
            ->orderBy('start_time')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Jadwal barber berhasil diambil.',
            'data' => $schedules->map(fn (BarberSchedule $schedule): array => $this->mapSchedule($schedule))->values(),
        ]);
    }

    public function store(Request $request, int $barbershopId, int $barberId): JsonResponse
    {
        $barberOrResponse = $this->resolveOwnedBarber($request, $barbershopId, $barberId);

        if ($barberOrResponse instanceof JsonResponse) {
            return $barberOrResponse;
        }

        $validated = $this->validatedSchedule($request);

        $schedule = DB::transaction(function () use ($barberOrResponse, $validated): BarberSchedule {
            $lockedBarber = $this->lockBarber($barberOrResponse);
            $this->ensureScheduleDoesNotOverlap(
                $lockedBarber,
                $validated['day'],
                $validated['start_time'],
                $validated['end_time']
            );

            return $lockedBarber->schedules()->create($validated);
        });

        return response()->json([
            'success' => true,
            'message' => 'Jadwal barber berhasil ditambahkan.',
            'data' => $this->mapSchedule($schedule),
        ], 201);
    }

    public function update(
        Request $request,
        int $barbershopId,
        int $barberId,
        int $scheduleId
    ): JsonResponse {
        $barberOrResponse = $this->resolveOwnedBarber($request, $barbershopId, $barberId);

        if ($barberOrResponse instanceof JsonResponse) {
            return $barberOrResponse;
        }

        $validated = $this->validatedSchedule($request);

        $updated = DB::transaction(function () use ($barberOrResponse, $scheduleId, $validated): ?BarberSchedule {
            $lockedBarber = $this->lockBarber($barberOrResponse);
            $schedule = $lockedBarber->schedules()
                ->whereKey($scheduleId)
                ->lockForUpdate()
                ->first();

            if (! $schedule) {
                return null;
            }

            $this->ensureScheduleDoesNotOverlap(
                $lockedBarber,
                $validated['day'],
                $validated['start_time'],
                $validated['end_time'],
                $schedule->barber_schedule_id
            );

            $schedule->update($validated);

            return $schedule;
        });

        if (! $updated) {
            return $this->resourceNotFound('Jadwal barber tidak ditemukan.');
        }

        return response()->json([
            'success' => true,
            'message' => 'Jadwal barber berhasil diperbarui.',
            'data' => $this->mapSchedule($updated),
        ]);
    }

    public function destroy(
        Request $request,
        int $barbershopId,
        int $barberId,
        int $scheduleId
    ): JsonResponse {
        $barberOrResponse = $this->resolveOwnedBarber($request, $barbershopId, $barberId);

        if ($barberOrResponse instanceof JsonResponse) {
            return $barberOrResponse;
        }

        $deleted = DB::transaction(function () use ($barberOrResponse, $scheduleId): bool {
            $lockedBarber = $this->lockBarber($barberOrResponse);
            $schedule = $lockedBarber->schedules()
                ->whereKey($scheduleId)
                ->lockForUpdate()
                ->first();

            if (! $schedule) {
                return false;
            }

            $schedule->delete();

            return true;
        });

        if (! $deleted) {
            return $this->resourceNotFound('Jadwal barber tidak ditemukan.');
        }

        return response()->json([
            'success' => true,
            'message' => 'Jadwal barber berhasil dihapus.',
            'data' => null,
        ]);
    }

    private function resolveOwnedBarber(
        Request $request,
        int $barbershopId,
        int $barberId
    ): Barber|JsonResponse {
        $owner = $this->requireApiOwner($request);
        $barbershop = $this->findOwnedBarbershop($owner, $barbershopId);

        if (! $barbershop) {
            return $this->ownedBarbershopNotFound();
        }

        $barber = Barber::query()
            ->withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $barbershop->go_barbershop_id)
            ->whereKey($barberId)
            ->first();

        if (! $barber) {
            return $this->resourceNotFound('Barber tidak ditemukan.');
        }

        return $barber;
    }

    /**
     * @return array{day: string, start_time: string, end_time: string, status: bool}
     */
    private function validatedSchedule(Request $request): array
    {
        $validated = $request->validate([
            'day' => ['required', 'string', 'in:'.implode(',', self::DAYS)],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => [
                'required',
                'date_format:H:i',
                'after:start_time',
            ],
            'status' => ['sometimes', 'boolean'],
        ], self::VALIDATION_MESSAGES);

        return [
            'day' => $validated['day'],
            'start_time' => $validated['start_time'].':00',
            'end_time' => $validated['end_time'].':00',
            'status' => (bool) ($validated['status'] ?? true),
        ];
    }

    private function lockBarber(Barber $barber): Barber
    {
        return Barber::query()
            ->withoutGlobalScope('tenant')
            ->whereKey($barber->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function ensureScheduleDoesNotOverlap(
        Barber $barber,
        string $day,
        string $startTime,
        string $endTime,
        ?int $exceptScheduleId = null
    ): void {
        $overlappingSchedules = $barber->schedules()
            ->where('day', $day)
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime);

        if ($exceptScheduleId !== null) {
            $overlappingSchedules->where('barber_schedule_id', '!=', $exceptScheduleId);
        }

        if ($overlappingSchedules->exists()) {
            throw ValidationException::withMessages([
                'start_time' => 'Rentang waktu bertabrakan dengan jadwal barber yang sudah ada.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function mapSchedule(BarberSchedule $schedule): array
    {
        return [
            'barber_schedule_id' => $schedule->barber_schedule_id,
            'barber_id' => $schedule->barber_id,
            'day' => $schedule->day,
            'start_time' => substr((string) $schedule->start_time, 0, 5),
            'end_time' => substr((string) $schedule->end_time, 0, 5),
            'status' => (bool) $schedule->status,
        ];
    }
}
