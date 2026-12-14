<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Barber;
use App\Models\Booking;
use App\Models\GoBarberShop;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

class AdminDashboardController extends Controller
{
    private const PERIODS = ['daily', 'weekly', 'monthly'];

    public function __invoke(Request $request): View
    {
        $validated = $request->validate([
            'barbershop_id' => ['nullable', 'integer', 'min:1'],
            'period' => ['nullable', 'in:'.implode(',', self::PERIODS)],
        ]);
        $period = $validated['period'] ?? 'daily';

        $barbershops = GoBarberShop::query()
            ->select(['go_barbershop_id', 'barbershop_name'])
            ->orderBy('barbershop_name')
            ->get();

        $selectedBarbershop = isset($validated['barbershop_id'])
            ? $barbershops->firstWhere(
                'go_barbershop_id',
                (int) $validated['barbershop_id']
            )
            : $barbershops->first();

        abort_if(
            isset($validated['barbershop_id']) && $selectedBarbershop === null,
            404
        );

        if ($selectedBarbershop === null) {
            return view('pages.admin.dashboard', [
                'barbershops' => $barbershops,
                'selectedBarbershop' => null,
                'period' => $period,
                'stats' => [
                    'bookings' => 0,
                    'today' => 0,
                    'pending' => 0,
                    'confirmed' => 0,
                    'completed' => 0,
                    'cancelled' => 0,
                    'services' => 0,
                    'barbers' => 0,
                    'revenue' => 0,
                ],
                'charts' => [
                    'labels' => [],
                    'bookings' => [],
                    'revenue' => [],
                    'serviceLabels' => [],
                    'serviceBookings' => [],
                    'barberLabels' => [],
                    'barberBookings' => [],
                ],
            ]);
        }

        $shopId = (int) $selectedBarbershop->go_barbershop_id;
        $today = CarbonImmutable::today('Asia/Jakarta');
        [$startDate, $buckets] = $this->periodBuckets($period, $today);

        $bookings = Booking::withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $shopId);
        $statusCounts = (clone $bookings)
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $services = Service::withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $shopId)
            ->orderBy('service_name')
            ->get([
                'service_id',
                'service_name',
                'price',
                'duration',
                'is_available',
            ]);
        $serviceBookings = (clone $bookings)
            ->selectRaw('service_id, COUNT(*) AS aggregate')
            ->groupBy('service_id')
            ->pluck('aggregate', 'service_id');
        $services = $services
            ->each(function (Service $service) use ($serviceBookings): void {
                $service->setAttribute(
                    'bookings_count',
                    (int) $serviceBookings->get($service->service_id, 0)
                );
            })
            ->sortByDesc('bookings_count')
            ->values();
        $availableServices = $services
            ->where('is_available', true)
            ->values();
        $popularServices = $services
            ->filter(fn (Service $service): bool => $service->bookings_count > 0)
            ->take(10)
            ->values();

        $barbers = Barber::withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $shopId)
            ->orderBy('barber_name')
            ->get(['barber_id', 'barber_name', 'specialty']);
        $barberBookings = (clone $bookings)
            ->selectRaw('barber_id, COUNT(*) AS aggregate')
            ->groupBy('barber_id')
            ->pluck('aggregate', 'barber_id');
        $barbers = $barbers
            ->each(function (Barber $barber) use ($barberBookings): void {
                $barber->setAttribute(
                    'bookings_count',
                    (int) $barberBookings->get($barber->barber_id, 0)
                );
            })
            ->sortByDesc('bookings_count')
            ->values();
        $bookingCountsByDate = (clone $bookings)
            ->whereDate('booking_date', '>=', $startDate->toDateString())
            ->whereDate('booking_date', '<=', $today->toDateString())
            ->selectRaw('booking_date, COUNT(*) AS aggregate')
            ->groupBy('booking_date')
            ->pluck('aggregate', 'booking_date');
        $bookingChart = $this->chartValues(
            $period,
            $buckets,
            $bookingCountsByDate
        );

        $paymentColumns = Schema::getColumnListing('payments');
        $amountColumn = $this->paymentColumn(
            $paymentColumns,
            'amount',
            'ammound'
        );
        $statusColumn = $this->paymentColumn(
            $paymentColumns,
            'payment_status',
            'paymand_status'
        );
        $payments = DB::table('payments as payments')
            ->join(
                'bookings as bookings',
                'payments.booking_id',
                '=',
                'bookings.booking_id'
            )
            ->where('bookings.go_barbershop_id', $shopId)
            ->where("payments.{$statusColumn}", 'paid')
            ->whereDate('payments.created_at', '>=', $startDate->toDateString())
            ->whereDate('payments.created_at', '<=', $today->toDateString());
        $revenue = (float) (clone $payments)->sum("payments.{$amountColumn}");
        $revenueByDate = (clone $payments)
            ->selectRaw(
                'DATE(payments.created_at) AS transaction_date, '.
                "SUM(payments.{$amountColumn}) AS aggregate"
            )
            ->groupByRaw('DATE(payments.created_at)')
            ->pluck('aggregate', 'transaction_date');
        $revenueChart = $this->chartValues(
            $period,
            $buckets,
            $revenueByDate
        );

        $topBarbers = $barbers->take(10)->values();

        return view('pages.admin.dashboard', [
            'barbershops' => $barbershops,
            'selectedBarbershop' => $selectedBarbershop,
            'period' => $period,
            'stats' => [
                'bookings' => (clone $bookings)->count(),
                'today' => (clone $bookings)
                    ->whereDate('booking_date', $today->toDateString())
                    ->count(),
                'pending' => (int) $statusCounts->get('pending', 0),
                'confirmed' => (int) $statusCounts->get('confirmed', 0),
                'completed' => (int) $statusCounts->get('completed', 0),
                'cancelled' => (int) $statusCounts->get('cancelled', 0),
                'services' => $availableServices->count(),
                'barbers' => $barbers->count(),
                'revenue' => $revenue,
            ],
            'charts' => [
                'labels' => array_column($buckets, 'label'),
                'bookings' => $bookingChart,
                'revenue' => $revenueChart,
                'serviceLabels' => $popularServices
                    ->pluck('service_name')
                    ->all(),
                'serviceBookings' => $popularServices
                    ->pluck('bookings_count')
                    ->all(),
                'barberLabels' => $topBarbers
                    ->pluck('barber_name')
                    ->all(),
                'barberBookings' => $topBarbers
                    ->pluck('bookings_count')
                    ->all(),
            ],
        ]);
    }

    /**
     * @return array{CarbonImmutable, list<array{key: string, label: string}>}
     */
    private function periodBuckets(
        string $period,
        CarbonImmutable $today
    ): array {
        if ($period === 'weekly') {
            $start = $today->startOfWeek()->subWeeks(7);
            $buckets = [];

            for ($week = 0; $week < 8; $week++) {
                $weekStart = $start->addWeeks($week);
                $buckets[] = [
                    'key' => $weekStart->toDateString(),
                    'label' => $weekStart->format('d M'),
                ];
            }

            return [$start, $buckets];
        }

        if ($period === 'monthly') {
            $start = $today->startOfMonth()->subMonths(11);
            $buckets = [];

            for ($month = 0; $month < 12; $month++) {
                $monthStart = $start->addMonths($month);
                $buckets[] = [
                    'key' => $monthStart->format('Y-m'),
                    'label' => $monthStart->format('M Y'),
                ];
            }

            return [$start, $buckets];
        }

        $start = $today->subDays(6);
        $buckets = [];

        for ($day = 0; $day < 7; $day++) {
            $date = $start->addDays($day);
            $buckets[] = [
                'key' => $date->toDateString(),
                'label' => $date->format('d M'),
            ];
        }

        return [$start, $buckets];
    }

    /**
     * @param  list<array{key: string, label: string}>  $buckets
     * @param  Collection<string, int|float|string>  $valuesByDate
     * @return list<int|float>
     */
    private function chartValues(
        string $period,
        array $buckets,
        iterable $valuesByDate
    ): array {
        $bucketIndexes = array_flip(array_column($buckets, 'key'));
        $values = array_fill(0, count($buckets), 0);

        foreach ($valuesByDate as $date => $value) {
            $date = CarbonImmutable::parse((string) $date);
            $key = match ($period) {
                'weekly' => $date->startOfWeek()->toDateString(),
                'monthly' => $date->format('Y-m'),
                default => $date->toDateString(),
            };

            if (isset($bucketIndexes[$key])) {
                $values[$bucketIndexes[$key]] += (float) $value;
            }
        }

        return $values;
    }

    /**
     * @param  list<string>  $columns
     */
    private function paymentColumn(
        array $columns,
        string $currentName,
        string $legacyName
    ): string {
        if (in_array($currentName, $columns, true)) {
            return $currentName;
        }

        if (in_array($legacyName, $columns, true)) {
            return $legacyName;
        }

        throw new LogicException(
            'Skema tabel payments tidak memiliki kolom transaksi yang didukung.'
        );
    }
}
