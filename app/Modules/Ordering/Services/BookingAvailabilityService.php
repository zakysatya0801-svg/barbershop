<?php

namespace App\Modules\Ordering\Services;

use App\Exceptions\BookingSlotConflictException;
use App\Models\Barber;
use App\Models\BarberSchedule;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\GoBarberShop;
use App\Models\Service;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BookingAvailabilityService
{
    private const BOOKING_TIMEZONE = 'Asia/Jakarta';

    private const SLOT_INTERVAL_MINUTES = 15;

    private const SLOT_HOLDING_STATUSES = [
        'pending',
        'confirmed',
    ];

    private const DAYS = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    public function __construct(
        private readonly TenantContext $tenantContext
    ) {}

    /**
     * @return array{
     *     barbershop_id: int,
     *     barber_id: int,
     *     service_id: int,
     *     date: string,
     *     duration_minutes: int,
     *     slots: list<array{start_time: string, end_time: string}>
     * }
     */
    public function availableSlots(
        int $barbershopId,
        int $barberId,
        int $serviceId,
        string $date
    ): array {
        $bookingDate = $this->validatedDate($date);
        $barbershop = GoBarberShop::query()->findOrFail($barbershopId);

        return $this->withinTenantContext(
            $barbershop,
            function () use (
                $barbershop,
                $barberId,
                $serviceId,
                $bookingDate
            ): array {
                $barber = $this->findBarber($barbershop, $barberId);
                $service = $this->findService($barbershop, $serviceId);
                $duration = $this->validatedDuration($service);
                $schedules = $this->activeSchedules($barber, $bookingDate);
                $occupiedIntervals = $this->occupiedIntervals(
                    $barber,
                    $bookingDate
                );

                return [
                    'barbershop_id' => $barbershop->go_barbershop_id,
                    'barber_id' => $barber->barber_id,
                    'service_id' => $service->service_id,
                    'date' => $bookingDate->toDateString(),
                    'duration_minutes' => $duration,
                    'slots' => $this->makeSlots(
                        $schedules,
                        $occupiedIntervals,
                        $duration
                    ),
                ];
            }
        );
    }

    public function createBooking(
        int $barbershopId,
        int $barberId,
        int $serviceId,
        string $date,
        string $startTime,
        string $customerName,
        string $customerWhatsApp,
        ?string $statusToken = null,
        ?string $bookingCode = null
    ): Booking {
        $bookingDate = $this->validatedDate($date);
        $normalizedWhatsApp = $this->normalizeWhatsApp($customerWhatsApp);
        $customerName = trim($customerName);

        return DB::transaction(function () use (
            $barbershopId,
            $barberId,
            $serviceId,
            $bookingDate,
            $startTime,
            $customerName,
            $normalizedWhatsApp,
            $statusToken,
            $bookingCode
        ): Booking {
            $barbershop = GoBarberShop::query()
                ->whereKey($barbershopId)
                ->lockForUpdate()
                ->firstOrFail();

            return $this->withinTenantContext(
                $barbershop,
                function () use (
                    $barbershop,
                    $barberId,
                    $serviceId,
                    $bookingDate,
                    $startTime,
                    $customerName,
                    $normalizedWhatsApp,
                    $statusToken,
                    $bookingCode
                ): Booking {
                    $barber = $this->findBarber(
                        $barbershop,
                        $barberId,
                        lockForUpdate: true
                    );
                    $service = $this->findService(
                        $barbershop,
                        $serviceId,
                        lockForUpdate: true
                    );
                    $duration = $this->validatedDuration($service);
                    $startMinute = $this->minutesFromTime($startTime);
                    $endMinute = $startMinute + $duration;
                    $schedules = $this->activeSchedules($barber, $bookingDate);

                    if (! $this->fitsActiveSchedule(
                        $schedules,
                        $startMinute,
                        $endMinute
                    )) {
                        throw ValidationException::withMessages([
                            'start_time' => [
                                'Slot tidak sesuai dengan shift aktif barber atau interval 15 menit. Muat ulang ketersediaan dan pilih slot yang tersedia.',
                            ],
                        ]);
                    }

                    $occupiedIntervals = $this->occupiedIntervals(
                        $barber,
                        $bookingDate,
                        lockForUpdate: true
                    );

                    if ($this->overlapsOccupiedInterval(
                        $startMinute,
                        $endMinute,
                        $occupiedIntervals
                    )) {
                        throw new BookingSlotConflictException(
                            'Slot reservasi sudah diambil. Silakan pilih waktu lain.'
                        );
                    }

                    $customer = Customer::query()->create([
                        'name' => $customerName,
                        'phone' => $normalizedWhatsApp,
                    ]);

                    $bookingAttributes = [
                        'service_id' => $service->service_id,
                        'barber_id' => $barber->barber_id,
                        'booking_date' => $bookingDate->toDateString(),
                        'time_slot' => $this->formatTime($startMinute).':00',
                        'end_time' => $this->formatTime($endMinute).':00',
                        'status' => 'pending',
                        'booking_code' => $bookingCode,
                    ];

                    if ($statusToken !== null) {
                        $bookingAttributes['status_token_hash'] = hash(
                            'sha256',
                            $statusToken
                        );
                    }

                    return $customer->bookings()->create($bookingAttributes);
                }
            );
        }, attempts: 3);
    }

    private function validatedDate(string $date): CarbonImmutable
    {
        $bookingDate = CarbonImmutable::parse(
            $date,
            self::BOOKING_TIMEZONE
        )->startOfDay();

        if ($bookingDate->isBefore(CarbonImmutable::today(self::BOOKING_TIMEZONE))) {
            throw ValidationException::withMessages([
                'date' => ['Tanggal reservasi tidak boleh sudah lewat.'],
            ]);
        }

        return $bookingDate;
    }

    private function normalizeWhatsApp(string $whatsApp): string
    {
        $digits = preg_replace('/\D+/', '', $whatsApp);

        if ($digits === null) {
            throw ValidationException::withMessages([
                'customer_whatsapp' => ['Nomor WhatsApp tidak valid.'],
            ]);
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        if (! preg_match('/^62[0-9]{8,13}$/', $digits)) {
            throw ValidationException::withMessages([
                'customer_whatsapp' => [
                    'Gunakan nomor WhatsApp Indonesia yang valid, seperti 081234567890 atau +6281234567890.',
                ],
            ]);
        }

        return $digits;
    }

    private function findBarber(
        GoBarberShop $barbershop,
        int $barberId,
        bool $lockForUpdate = false
    ): Barber {
        $query = Barber::query()
            ->where('go_barbershop_id', $barbershop->go_barbershop_id)
            ->whereKey($barberId);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function findService(
        GoBarberShop $barbershop,
        int $serviceId,
        bool $lockForUpdate = false
    ): Service {
        $query = Service::query()
            ->where('go_barbershop_id', $barbershop->go_barbershop_id)
            ->where('is_available', true)
            ->whereKey($serviceId);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function validatedDuration(Service $service): int
    {
        if ($service->duration < 1) {
            throw new \LogicException(
                'Durasi layanan harus lebih besar dari nol menit.'
            );
        }

        return $service->duration;
    }

    /**
     * @return Collection<int, BarberSchedule>
     */
    private function activeSchedules(
        Barber $barber,
        CarbonImmutable $bookingDate
    ): Collection {
        return $barber->schedules()
            ->where('day', self::DAYS[$bookingDate->isoWeekday()])
            ->where('status', true)
            ->orderBy('start_time')
            ->get(['start_time', 'end_time']);
    }

    /**
     * @return list<array{start: int, end: int}>
     */
    private function occupiedIntervals(
        Barber $barber,
        CarbonImmutable $bookingDate,
        bool $lockForUpdate = false
    ): array {
        $query = Booking::query()
            ->where('go_barbershop_id', $barber->go_barbershop_id)
            ->where('barber_id', $barber->barber_id)
            ->whereDate('booking_date', $bookingDate->toDateString())
            ->whereIn('status', self::SLOT_HOLDING_STATUSES)
            ->with('service');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->get()
            ->map(function (Booking $booking): array {
                $start = $this->minutesFromTime($booking->time_slot);
                $end = $booking->end_time !== null
                    ? $this->minutesFromTime($booking->end_time)
                    : $start + $booking->service->duration;

                return ['start' => $start, 'end' => $end];
            })
            ->all();
    }

    /**
     * @param  Collection<int, BarberSchedule>  $schedules
     * @param  list<array{start: int, end: int}>  $occupiedIntervals
     * @return list<array{start_time: string, end_time: string}>
     */
    private function makeSlots(
        Collection $schedules,
        array $occupiedIntervals,
        int $duration
    ): array {
        $slots = [];

        foreach ($schedules as $schedule) {
            $shiftStart = $this->minutesFromTime($schedule->start_time);
            $shiftEnd = $this->minutesFromTime($schedule->end_time);

            for (
                $start = $shiftStart;
                $start + $duration <= $shiftEnd;
                $start += self::SLOT_INTERVAL_MINUTES
            ) {
                $end = $start + $duration;

                if ($this->overlapsOccupiedInterval(
                    $start,
                    $end,
                    $occupiedIntervals
                )) {
                    continue;
                }

                $slots[] = [
                    'start_time' => $this->formatTime($start),
                    'end_time' => $this->formatTime($end),
                ];
            }
        }

        return $slots;
    }

    /**
     * @param  Collection<int, BarberSchedule>  $schedules
     */
    private function fitsActiveSchedule(
        Collection $schedules,
        int $start,
        int $end
    ): bool {
        foreach ($schedules as $schedule) {
            $shiftStart = $this->minutesFromTime($schedule->start_time);
            $shiftEnd = $this->minutesFromTime($schedule->end_time);

            if (
                $start >= $shiftStart
                && $end <= $shiftEnd
                && ($start - $shiftStart) % self::SLOT_INTERVAL_MINUTES === 0
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{start: int, end: int}>  $occupiedIntervals
     */
    private function overlapsOccupiedInterval(
        int $start,
        int $end,
        array $occupiedIntervals
    ): bool {
        foreach ($occupiedIntervals as $interval) {
            if ($start < $interval['end'] && $end > $interval['start']) {
                return true;
            }
        }

        return false;
    }

    private function minutesFromTime(string $time): int
    {
        [$hours, $minutes] = array_map(
            'intval',
            explode(':', substr($time, 0, 5))
        );

        return $hours * 60 + $minutes;
    }

    private function formatTime(int $minutes): string
    {
        return sprintf(
            '%02d:%02d',
            intdiv($minutes, 60),
            $minutes % 60
        );
    }

    private function withinTenantContext(
        GoBarberShop $barbershop,
        Closure $callback
    ): mixed {
        $previousBarbershop = $this->tenantContext->has()
            ? $this->tenantContext->goBarberShop()
            : null;

        $this->tenantContext->set($barbershop);

        try {
            return $callback();
        } finally {
            if ($previousBarbershop !== null) {
                $this->tenantContext->set($previousBarbershop);
            } else {
                $this->tenantContext->clear();
            }
        }
    }
}
