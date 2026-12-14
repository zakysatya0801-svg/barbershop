<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Barber;
use App\Models\Booking;
use App\Models\GoBarberShop;
use App\Models\Service;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class AdminStoreDataController extends Controller
{
    private const BOOKING_STATUS_LABELS = [
        'pending' => 'Menunggu konfirmasi',
        'confirmed' => 'Dikonfirmasi',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
    ];

    public function barbershops(): View
    {
        $barbershops = GoBarberShop::query()
            ->with(['location', 'owner'])
            ->orderBy('barbershop_name')
            ->get();

        return view('pages.admin.data-list', [
            'title' => 'Data Barbershop',
            'description' => 'Daftar toko yang terdaftar di GoBarber.',
            'columns' => ['Nama Barbershop', 'Pemilik', 'Lokasi'],
            'rows' => $barbershops->map(fn (GoBarberShop $barbershop): array => [
                'cells' => [
                    $barbershop->barbershop_name,
                    $barbershop->owner?->nama_owners ?? '—',
                    $barbershop->location_label ?: 'Lokasi belum tersedia',
                ],
                'dashboardShopId' => $barbershop->go_barbershop_id,
            ]),
            'barbershops' => $barbershops,
            'selectedBarbershop' => null,
            'filterRoute' => null,
            'requiresStore' => false,
            'emptyMessage' => 'Belum ada barbershop terdaftar.',
            'pagination' => null,
            'showDashboardLink' => true,
        ]);
    }

    public function barbers(Request $request): View
    {
        [$barbershops, $selectedBarbershop] = $this->storeSelection($request);
        $rows = collect();

        if ($selectedBarbershop !== null) {
            $shopId = (int) $selectedBarbershop->go_barbershop_id;
            $bookingCounts = Booking::withoutGlobalScope('tenant')
                ->where('go_barbershop_id', $shopId)
                ->selectRaw('barber_id, COUNT(*) AS aggregate')
                ->groupBy('barber_id')
                ->pluck('aggregate', 'barber_id');

            $rows = Barber::withoutGlobalScope('tenant')
                ->where('go_barbershop_id', $shopId)
                ->orderBy('barber_name')
                ->get(['barber_id', 'barber_name', 'specialty'])
                ->map(fn (Barber $barber): array => [
                    'cells' => [
                        $barber->barber_name,
                        $barber->specialty ?: '—',
                        (string) $bookingCounts->get($barber->barber_id, 0),
                    ],
                ]);
        }

        return $this->listingView(
            'Data Barber',
            'Daftar barber dan jumlah booking di toko yang dipilih.',
            ['Nama Barber', 'Spesialisasi', 'Jumlah Booking'],
            $rows,
            $barbershops,
            $selectedBarbershop,
            'admin.barbers.index',
            'Belum ada barber di toko ini.'
        );
    }

    public function services(Request $request): View
    {
        [$barbershops, $selectedBarbershop] = $this->storeSelection($request);
        $rows = collect();

        if ($selectedBarbershop !== null) {
            $rows = Service::withoutGlobalScope('tenant')
                ->where('go_barbershop_id', $selectedBarbershop->go_barbershop_id)
                ->where('is_available', true)
                ->orderBy('service_name')
                ->get(['service_name', 'price', 'duration'])
                ->map(fn (Service $service): array => [
                    'cells' => [
                        $service->service_name,
                        'Rp'.number_format((float) $service->price, 0, ',', '.'),
                        $service->duration.' menit',
                    ],
                ]);
        }

        return $this->listingView(
            'Data Layanan',
            'Daftar layanan yang tersedia di toko yang dipilih.',
            ['Nama Layanan', 'Harga', 'Durasi'],
            $rows,
            $barbershops,
            $selectedBarbershop,
            'admin.services.index',
            'Belum ada layanan tersedia di toko ini.'
        );
    }

    public function bookings(Request $request): View
    {
        [$barbershops, $selectedBarbershop] = $this->storeSelection($request);
        $bookings = null;
        $rows = collect();

        if ($selectedBarbershop !== null) {
            $bookings = Booking::withoutGlobalScope('tenant')
                ->where('go_barbershop_id', $selectedBarbershop->go_barbershop_id)
                ->with([
                    'customer',
                    'service' => fn (BelongsTo $relation) => $relation->getQuery()
                        ->withoutGlobalScope('tenant')
                        ->where('go_barbershop_id', $selectedBarbershop->go_barbershop_id),
                    'barber' => fn (BelongsTo $relation) => $relation->getQuery()
                        ->withoutGlobalScope('tenant')
                        ->where('go_barbershop_id', $selectedBarbershop->go_barbershop_id),
                ])
                ->orderByDesc('booking_date')
                ->orderByDesc('booking_id')
                ->paginate(15)
                ->withQueryString();

            $rows = $bookings->getCollection()
                ->map(fn (Booking $booking): array => [
                    'cells' => [
                        $booking->booking_code ?: '—',
                        $booking->customer?->name ?? '—',
                        $booking->service?->service_name ?? '—',
                        $booking->barber?->barber_name ?? '—',
                        $booking->booking_date->format('d-m-Y').' · '.
                            substr($booking->time_slot, 0, 5),
                        self::BOOKING_STATUS_LABELS[$booking->status]
                            ?? ucfirst($booking->status),
                    ],
                ]);
        }

        return $this->listingView(
            'Data Booking',
            'Daftar booking terbaru dari toko yang dipilih.',
            ['Kode', 'Pelanggan', 'Layanan', 'Barber', 'Jadwal', 'Status'],
            $rows,
            $barbershops,
            $selectedBarbershop,
            'admin.bookings.index',
            'Belum ada booking di toko ini.',
            $bookings
        );
    }

    /**
     * @return array{Collection<int, GoBarberShop>, ?GoBarberShop}
     */
    private function storeSelection(Request $request): array
    {
        $validated = $request->validate([
            'barbershop_id' => ['nullable', 'integer', 'min:1'],
        ]);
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

        return [$barbershops, $selectedBarbershop];
    }

    /**
     * @param  Collection<int, GoBarberShop>  $barbershops
     * @param  Collection<int, array{cells: list<string>, dashboardShopId?: int}>  $rows
     */
    private function listingView(
        string $title,
        string $description,
        array $columns,
        Collection $rows,
        Collection $barbershops,
        ?GoBarberShop $selectedBarbershop,
        string $filterRoute,
        string $emptyMessage,
        ?LengthAwarePaginator $pagination = null
    ): View {
        return view('pages.admin.data-list', [
            'title' => $title,
            'description' => $description,
            'columns' => $columns,
            'rows' => $rows,
            'barbershops' => $barbershops,
            'selectedBarbershop' => $selectedBarbershop,
            'filterRoute' => $filterRoute,
            'requiresStore' => true,
            'emptyMessage' => $emptyMessage,
            'pagination' => $pagination,
            'showDashboardLink' => false,
        ]);
    }
}
