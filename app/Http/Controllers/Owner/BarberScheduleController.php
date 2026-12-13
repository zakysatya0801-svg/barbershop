<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Barber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BarberScheduleController extends Controller
{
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

    public function index(Request $request, int $barber): View
    {
        $ownedBarber = $this->findOwnedBarber($request, $barber);
        $schedules = $ownedBarber->schedules()
            ->orderBy('day')
            ->orderBy('start_time')
            ->get();

        return view('base-client.barber-schedules', [
            'barber' => $ownedBarber,
            'schedules' => $schedules,
        ]);
    }

    public function create(Request $request, int $barber): View
    {
        return view('base-client.barber-schedule-create', [
            'barber' => $this->findOwnedBarber($request, $barber),
            'days' => self::DAYS,
        ]);
    }

    public function store(Request $request, int $barber): RedirectResponse
    {
        $ownedBarber = $this->findOwnedBarber($request, $barber);
        $validated = $this->validatedSchedule($request);

        DB::transaction(function () use ($ownedBarber, $validated): void {
            $lockedBarber = $this->lockBarber($ownedBarber);

            $this->ensureScheduleDoesNotOverlap(
                $lockedBarber,
                $validated['day'],
                $validated['start_time'],
                $validated['end_time']
            );

            $lockedBarber->schedules()->create($validated);
        });

        return redirect()
            ->route('owner.barber.schedules.index', [
                'barber' => $ownedBarber->barber_id,
            ])
            ->with('success', 'Jadwal barber berhasil ditambahkan.');
    }

    public function edit(Request $request, int $barber, int $schedule): View
    {
        $ownedBarber = $this->findOwnedBarber($request, $barber);
        $barberSchedule = $ownedBarber->schedules()
            ->whereKey($schedule)
            ->firstOrFail();

        return view('base-client.barber-schedule-edit', [
            'barber' => $ownedBarber,
            'schedule' => $barberSchedule,
            'days' => self::DAYS,
        ]);
    }

    public function update(
        Request $request,
        int $barber,
        int $schedule
    ): RedirectResponse {
        $ownedBarber = $this->findOwnedBarber($request, $barber);
        $validated = $this->validatedSchedule($request);

        DB::transaction(function () use (
            $ownedBarber,
            $schedule,
            $validated
        ): void {
            $lockedBarber = $this->lockBarber($ownedBarber);
            $barberSchedule = $lockedBarber->schedules()
                ->whereKey($schedule)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureScheduleDoesNotOverlap(
                $lockedBarber,
                $validated['day'],
                $validated['start_time'],
                $validated['end_time'],
                $barberSchedule->barber_schedule_id
            );

            $barberSchedule->update($validated);
        });

        return redirect()
            ->route('owner.barber.schedules.index', [
                'barber' => $ownedBarber->barber_id,
            ])
            ->with('success', 'Jadwal barber berhasil diperbarui.');
    }

    public function destroy(
        Request $request,
        int $barber,
        int $schedule
    ): RedirectResponse {
        $ownedBarber = $this->findOwnedBarber($request, $barber);

        DB::transaction(function () use ($ownedBarber, $schedule): void {
            $lockedBarber = $this->lockBarber($ownedBarber);
            $lockedBarber->schedules()
                ->whereKey($schedule)
                ->lockForUpdate()
                ->firstOrFail()
                ->delete();
        });

        return redirect()
            ->route('owner.barber.schedules.index', [
                'barber' => $ownedBarber->barber_id,
            ])
            ->with('success', 'Jadwal barber berhasil dihapus.');
    }

    private function findOwnedBarber(Request $request, int $barberId): Barber
    {
        $admin = $request->user()->admin;

        if (! $admin || $admin->role !== 'owner') {
            abort(403, 'Akses khusus Owner.');
        }

        $owner = $admin->owners()->firstOrFail();
        $barbershopIds = $owner->goBarberShops()
            ->pluck('go_barbershop_id');

        return Barber::withoutGlobalScope('tenant')
            ->whereIn('go_barbershop_id', $barbershopIds)
            ->whereKey($barberId)
            ->firstOrFail();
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
            'status' => ['required', 'boolean'],
        ], self::VALIDATION_MESSAGES);

        return [
            'day' => $validated['day'],
            'start_time' => $validated['start_time'].':00',
            'end_time' => $validated['end_time'].':00',
            'status' => (bool) $validated['status'],
        ];
    }

    private function lockBarber(Barber $barber): Barber
    {
        return Barber::withoutGlobalScope('tenant')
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
            $overlappingSchedules->where(
                'barber_schedule_id',
                '!=',
                $exceptScheduleId
            );
        }

        if ($overlappingSchedules->exists()) {
            throw ValidationException::withMessages([
                'start_time' => 'Rentang waktu bertabrakan dengan jadwal barber yang sudah ada.',
            ]);
        }
    }
}
