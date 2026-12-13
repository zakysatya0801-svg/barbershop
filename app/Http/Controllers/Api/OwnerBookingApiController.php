<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ResolvesApiOwner;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\GoBarberShop;
use App\Models\Owner;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OwnerBookingApiController extends Controller
{
    use ResolvesApiOwner;

    public function __construct(
        private readonly TenantContext $tenantContext
    ) {}

    public function index(Request $request): JsonResponse
    {
        $owner = $this->requireApiOwner($request);

        $validated = $request->validate([
            'barbershop_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'string', Rule::in(Booking::STATUSES)],
        ]);

        $shopIds = $owner->goBarberShops()->pluck('go_barbershop_id');

        if (isset($validated['barbershop_id'])) {
            $shopIds = $shopIds->intersect([(int) $validated['barbershop_id']]);
        }

        $bookings = Booking::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('go_barbershop_id', $shopIds)
            ->when(
                isset($validated['status']),
                fn (Builder $query) => $query->where('status', $validated['status'])
            )
            ->with([
                'customer',
                'service' => fn ($query) => $query->withoutGlobalScope('tenant'),
                'barber' => fn ($query) => $query->withoutGlobalScope('tenant'),
                'goBarberShop',
            ])
            ->latest('booking_date')
            ->latest('created_at')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar reservasi berhasil diambil.',
            'data' => $bookings->map(fn (Booking $booking): array => $this->mapBooking($booking))->values(),
        ]);
    }

    public function show(Request $request, int $bookingId): JsonResponse
    {
        $owner = $this->requireApiOwner($request);
        $booking = $this->findOwnedBooking($owner, $bookingId);

        if (! $booking) {
            return $this->resourceNotFound('Reservasi tidak ditemukan.');
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail reservasi berhasil diambil.',
            'data' => $this->mapBooking($booking),
        ]);
    }

    public function updateStatus(Request $request, int $bookingId): JsonResponse
    {
        $owner = $this->requireApiOwner($request);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(Booking::STATUSES)],
        ]);

        $existing = $this->findOwnedBooking($owner, $bookingId);

        if (! $existing) {
            return $this->resourceNotFound('Reservasi tidak ditemukan.');
        }

        $shop = GoBarberShop::query()->findOrFail($existing->go_barbershop_id);

        $this->tenantContext->set($shop);

        try {
            $booking = DB::transaction(function () use ($bookingId, $validated, $shop): Booking {
                // Query ulang dengan tenant aktif agar hook saving Booking valid.
                $locked = Booking::query()
                    ->where('go_barbershop_id', $shop->go_barbershop_id)
                    ->whereKey($bookingId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $locked->canTransitionTo($validated['status'])) {
                    throw ValidationException::withMessages([
                        'status' => 'Transisi status reservasi tersebut tidak diperbolehkan.',
                    ]);
                }

                $locked->status = $validated['status'];
                $locked->save();

                return $locked;
            }, attempts: 3);

            $booking->load([
                'customer',
                'service' => fn ($query) => $query->withoutGlobalScope('tenant'),
                'barber' => fn ($query) => $query->withoutGlobalScope('tenant'),
                'goBarberShop',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Status reservasi berhasil diperbarui.',
                'data' => $this->mapBooking($booking),
            ]);
        } finally {
            $this->tenantContext->clear();
        }
    }

    private function findOwnedBooking(Owner $owner, int $bookingId): ?Booking
    {
        $shopIds = $owner->goBarberShops()->pluck('go_barbershop_id');

        $booking = Booking::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('go_barbershop_id', $shopIds)
            ->whereKey($bookingId)
            ->with([
                'customer',
                'service' => fn ($query) => $query->withoutGlobalScope('tenant'),
                'barber' => fn ($query) => $query->withoutGlobalScope('tenant'),
                'goBarberShop',
            ])
            ->first();

        return $booking;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapBooking(Booking $booking): array
    {
        return [
            'booking_id' => $booking->booking_id,
            'barbershop_id' => $booking->go_barbershop_id,
            'barbershop_name' => $booking->goBarberShop?->barbershop_name,
            'customer_name' => $booking->customer?->name,
            'customer_whatsapp' => $booking->customer?->phone,
            'service_id' => $booking->service_id,
            'service_name' => $booking->service?->service_name,
            'service_price' => $booking->service?->price,
            'barber_id' => $booking->barber_id,
            'barber_name' => $booking->barber?->barber_name,
            'date' => $booking->booking_date?->toDateString(),
            'start_time' => substr((string) $booking->time_slot, 0, 5),
            'end_time' => $booking->end_time === null
                ? null
                : substr((string) $booking->end_time, 0, 5),
            'status' => $booking->status,
            'allowed_transitions' => $booking->availableStatusTransitions(),
        ];
    }
}
