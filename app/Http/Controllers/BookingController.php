<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingSlotConflictException;
use App\Models\GoBarberShop;
use App\Modules\Catalog\Services\PublicCatalogQuery;
use App\Modules\Ordering\Services\BookingAvailabilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function reservationLookup(): View
    {
        $lookup = session()->pull('reservation_lookup');
        $reservations = new EloquentCollection;

        if (is_array($lookup)) {
            $reservations = $this->findCustomerReservations(
                $lookup['booking_code']
            );
        }

        return view('booking-barber.reservation', [
            'reservations' => $reservations,
            'bookingCode' => $lookup['booking_code'] ?? '',
            'notFound' => is_array($lookup) && $reservations->isEmpty(),
            'canCancel' => $this->canCancelReservations($reservations),
        ]);
    }

    public function lookupReservation(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'booking_code' => ['required', 'string', 'max:35'],
        ], [
            'booking_code.required' => 'Kode booking wajib diisi.',
        ]);

        return redirect()
            ->route('booking.reservation')
            ->with('reservation_lookup', [
                'booking_code' => strtoupper(trim($validated['booking_code'])),
            ]);
    }

    public function cancelReservation(
        Request $request,
        TenantContext $tenantContext
    ): RedirectResponse {
        $validated = $request->validate([
            'booking_code' => ['required', 'string', 'max:35'],
            'cancellation_reason' => ['required', 'string', 'max:500'],
        ], [
            'booking_code.required' => 'Kode booking wajib diisi.',
            'cancellation_reason.required' => 'Alasan pembatalan wajib diisi.',
            'cancellation_reason.max' => 'Alasan pembatalan maksimal 500 karakter.',
        ]);

        $bookingCode = strtoupper(trim($validated['booking_code']));
        $reservations = $this->findCustomerReservations($bookingCode);

        if ($reservations->isEmpty()) {
            return redirect()
                ->route('booking.reservation')
                ->withErrors([
                    'booking_code' => 'Booking tidak ditemukan. Periksa kembali kode booking.',
                ])
                ->withInput();
        }

        $status = $reservations->first()->status;

        if (
            ! in_array($status, ['pending', 'confirmed'], true) ||
            $reservations->contains(
                fn (Booking $booking): bool => $booking->status !== $status
            )
        ) {
            return redirect()
                ->route('booking.reservation')
                ->with('reservation_lookup', [
                    'booking_code' => $bookingCode,
                ])
                ->withErrors([
                    'booking_code' => 'Booking ini tidak dapat dibatalkan karena statusnya sudah berubah atau sudah diproses.',
                ])
                ->withInput();
        }

        $firstReservation = $reservations->first();

        $tenantContext->set($firstReservation->goBarberShop);

        try {
            $updated = DB::transaction(function () use (
                $bookingCode,
                $firstReservation,
                $reservations,
                $status,
                $validated
            ): bool {
                $group = Booking::query()
                    ->where('booking_code', $bookingCode)
                    ->where('customer_id', $firstReservation->customer_id)
                    ->where('go_barbershop_id', $firstReservation->go_barbershop_id)
                    ->lockForUpdate()
                    ->get();

                if (
                    $group->count() !== $reservations->count() ||
                    $group->isEmpty() ||
                    $group->contains(
                        fn (Booking $booking): bool => $booking->status !== $status
                    )
                ) {
                    return false;
                }

                foreach ($group as $booking) {
                    $booking->status = 'cancelled';
                    $booking->cancellation_reason = trim(
                        $validated['cancellation_reason']
                    );
                    $booking->cancelled_at = now();

                    $booking->save();
                }

                return true;
            });
        } finally {
            $tenantContext->clear();
        }

        if (! $updated) {
            return redirect()
                ->route('booking.reservation')
                ->with('reservation_lookup', [
                    'booking_code' => $bookingCode,
                ])
                ->withErrors([
                    'booking_code' => 'Booking sudah berubah atau sedang diproses. Silakan cek status terbaru.',
                ])
                ->withInput();
        }

        return redirect()
            ->route('booking.reservation')
            ->with('reservation_lookup', [
                'booking_code' => $bookingCode,
            ])
            ->with(
                'success',
                'Booking berhasil dibatalkan.'
            );
    }

    /**
     * @return EloquentCollection<int, Booking>
     */
    private function findCustomerReservations(
        string $bookingCode
    ): EloquentCollection {
        $firstReservation = Booking::withoutGlobalScope('tenant')
            ->where('booking_code', $bookingCode)
            ->first();

        if (! $firstReservation) {
            return new EloquentCollection;
        }

        return Booking::withoutGlobalScope('tenant')
            ->with([
                'customer',
                'service' => fn (BelongsTo $query) => $query->getQuery()
                    ->withoutGlobalScope('tenant'),
                'barber' => fn (BelongsTo $query) => $query->getQuery()
                    ->withoutGlobalScope('tenant'),
                'goBarberShop',
            ])
            ->where('booking_code', $bookingCode)
            ->where('customer_id', $firstReservation->customer_id)
            ->where('go_barbershop_id', $firstReservation->go_barbershop_id)
            ->orderBy('booking_id')
            ->get();
    }

    /**
     * @param  EloquentCollection<int, Booking>  $reservations
     */
    private function canCancelReservations(EloquentCollection $reservations): bool
    {
        if ($reservations->isEmpty()) {
            return false;
        }

        $status = $reservations->first()->status;

        if (
            ! in_array($status, ['pending', 'confirmed'], true) ||
            $reservations->contains(
                fn (Booking $booking): bool => $booking->status !== $status
            )
        ) {
            return false;
        }

        return true;
    }

    // LANGKAH 1: PILIH LAYANAN
    public function services($shop)
    {
        $barbershop = GoBarberShop::with('location')
            ->where('go_barbershop_id', $shop)
            ->firstOrFail();

        $services = app(PublicCatalogQuery::class)
            ->forBarbershop($barbershop)['services']
            ->where('is_available', true)
            ->values();

        return view('booking-barber.services', compact(
            'barbershop',
            'services'
        ));
    }

    // SIMPAN LAYANAN YANG DIPILIH
    public function storeServices(Request $request, $shop)
    {
        $barbershop = GoBarberShop::where('go_barbershop_id', $shop)
            ->firstOrFail();

        $validated = $request->validate([
            'service_ids' => ['required', 'array', 'size:1'],
            'service_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $availableServices = app(PublicCatalogQuery::class)
            ->forBarbershop($barbershop)['services'];

        $serviceIds = $availableServices
            ->whereIn('service_id', $validated['service_ids'])
            ->where('is_available', true)
            ->pluck('service_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (count($serviceIds) !== count($validated['service_ids'])) {
            throw ValidationException::withMessages([
                'service_ids' => 'Layanan tidak valid atau sudah tidak tersedia.',
            ]);
        }

        session([
            'booking' => [
                'shop_id' => $barbershop->go_barbershop_id,
                'service_ids' => $serviceIds,
            ],
        ]);

        return redirect()->route('booking.schedule', $shop);
    }

    // LANGKAH 2: PILIH BARBER DAN JADWAL
    public function schedule($shop)
    {
        $barbershop = GoBarberShop::with('location')
            ->where('go_barbershop_id', $shop)
            ->firstOrFail();

        $booking = session('booking');

        if (
            ! $booking ||
            ($booking['shop_id'] ?? null) != $barbershop->go_barbershop_id ||
            empty($booking['service_ids'])
        ) {
            return redirect()->route('booking', $shop)
                ->with('error', 'Silakan pilih layanan terlebih dahulu.');
        }

        $catalog = app(PublicCatalogQuery::class)
            ->forBarbershop($barbershop);

        $services = $catalog['services']
            ->whereIn('service_id', $booking['service_ids'])
            ->values();

        if ($services->count() !== count($booking['service_ids'])) {
            return redirect()->route('booking', $shop)
                ->with('error', 'Data layanan tidak ditemukan. Silakan pilih kembali.');
        }

        $barbers = $catalog['barbers'];

        return view('booking-barber.schedule', compact(
            'barbershop',
            'services',
            'barbers'
        ));
    }

    // SIMPAN BARBER DAN JADWAL
    public function storeSchedule(
        Request $request,
        BookingAvailabilityService $bookingAvailability,
        $shop
    )
    {
        $barbershop = GoBarberShop::where('go_barbershop_id', $shop)
            ->firstOrFail();

        $booking = session('booking');

        if (
            ! $booking ||
            ($booking['shop_id'] ?? null) != $barbershop->go_barbershop_id ||
            empty($booking['service_ids'])
        ) {
            return redirect()->route('booking', $shop);
        }

        $validated = $request->validate([
            'barber_id' => ['required', 'integer'],
            'booking_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:today',
            ],
            'booking_time' => ['required', 'date_format:H:i'],
        ]);

        $barbers = app(PublicCatalogQuery::class)
            ->forBarbershop($barbershop)['barbers'];

        $barber = $barbers->firstWhere(
            'barber_id',
            $validated['barber_id']
        );

        if (! $barber) {
            throw ValidationException::withMessages([
                'barber_id' => 'Barber tidak ditemukan pada barbershop ini.',
            ]);
        }

        $serviceIds = $booking['service_ids'];
        $availability = $bookingAvailability->availableSlots(
            (int) $barbershop->go_barbershop_id,
            (int) $barber->barber_id,
            (int) $serviceIds[0],
            $validated['booking_date']
        );
        $selectedSlotIsAvailable = collect($availability['slots'])
            ->contains(
                fn (array $slot): bool => $slot['start_time']
                    === $validated['booking_time']
            );

        if (! $selectedSlotIsAvailable) {
            throw ValidationException::withMessages([
                'booking_time' => [
                    'Slot tidak tersedia pada shift aktif barber untuk tanggal ini. Pilih salah satu slot yang tersedia.',
                ],
            ]);
        }

        session([
            'booking.barber_id' => $barber->barber_id,
            'booking.barber_name' => $barber->barber_name,
            'booking.booking_date' => $validated['booking_date'],
            'booking.booking_time' => $validated['booking_time'],
        ]);

        return redirect()->route('booking.payment', $shop);
    }

    // LANGKAH 3: PEMBAYARAN
    public function payment($shop)
    {
        $barbershop = GoBarberShop::where('go_barbershop_id', $shop)
            ->firstOrFail();

        $booking = session('booking');

        if (
            ! $booking ||
            ($booking['shop_id'] ?? null) != $barbershop->go_barbershop_id ||
            empty($booking['barber_id']) ||
            empty($booking['service_ids'])
        ) {
            return redirect()->route('booking', $shop);
        }

        $services = app(PublicCatalogQuery::class)
            ->forBarbershop($barbershop)['services']
            ->whereIn('service_id', $booking['service_ids'])
            ->values();

        if ($services->count() !== count($booking['service_ids'])) {
            return redirect()->route('booking', $shop)
                ->with('error', 'Data layanan tidak ditemukan. Silakan ulangi booking.');
        }

        $total = $services->sum('price');
        $duration = $services->sum('duration');

        return view('booking-barber.payment', compact(
            'barbershop',
            'booking',
            'services',
            'total',
            'duration'
        ));
    }

    // KONFIRMASI PEMBAYARAN SIMULASI BERHASIL
    public function confirmPayment(
        Request $request,
        BookingAvailabilityService $bookingAvailability,
        int|string $shop
    ): RedirectResponse {
        $barbershop = GoBarberShop::where('go_barbershop_id', $shop)
            ->firstOrFail();

        $booking = session('booking');

        if (
            ! $booking ||
            ($booking['shop_id'] ?? null) != $barbershop->go_barbershop_id ||
            empty($booking['barber_id']) ||
            ! is_array($booking['service_ids'] ?? null) ||
            count($booking['service_ids']) !== 1 ||
            empty($booking['booking_date']) ||
            empty($booking['booking_time'])
        ) {
            return redirect()->route('booking', $shop)
                ->with('error', 'Data booking tidak lengkap. Silakan ulangi booking.');
        }

        if (! empty($booking['booking_id'])) {
            return redirect()->route('booking.success', $shop);
        }

        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_whatsapp' => [
                'required',
                'string',
                'max:30',
                'regex:/^\+?[0-9()\s.-]+$/',
            ],
        ]);

        $booking['customer_name'] = $validated['customer_name'];
        $booking['customer_whatsapp'] = $validated['customer_whatsapp'];
        session(['booking' => $booking]);
        $bookingCode = $booking['booking_code']
            ?? 'GB-'.strtoupper(bin2hex(random_bytes(4)));

        try {
            $persistedBooking = $bookingAvailability->createBooking(
                (int) $barbershop->go_barbershop_id,
                (int) $booking['barber_id'],
                (int) $booking['service_ids'][0],
                $booking['booking_date'],
                $booking['booking_time'],
                $validated['customer_name'],
                $validated['customer_whatsapp']
            );
        } catch (BookingSlotConflictException $exception) {
            return redirect()
                ->route('booking.schedule', $shop)
                ->withErrors(['booking_time' => $exception->getMessage()])
                ->withInput([
                    'barber_id' => $booking['barber_id'],
                    'booking_date' => $booking['booking_date'],
                    'booking_time' => $booking['booking_time'],
                ]);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();

            if (! isset($errors['start_time'])) {
                throw $exception;
            }

            return redirect()
                ->route('booking.schedule', $shop)
                ->withErrors(['booking_time' => $errors['start_time']])
                ->withInput([
                    'barber_id' => $booking['barber_id'],
                    'booking_date' => $booking['booking_date'],
                    'booking_time' => $booking['booking_time'],
                ]);
        }

        $booking['booking_code'] = $bookingCode;
        $booking['booking_id'] = $persistedBooking->booking_id;
        $booking['payment_status'] = 'simulasi';
        $booking['reservation_status'] = $persistedBooking->status;

        $tenantContext = app(TenantContext::class);
        $tenantContext->set($barbershop);

        try {
            $booking['booking_ids'] = DB::transaction(
                function () use ($validated, $booking, $services): array {
                    Barber::withoutGlobalScope('tenant')
                        ->where('go_barbershop_id', $booking['shop_id'])
                        ->whereKey($booking['barber_id'])
                        ->lockForUpdate()
                        ->firstOrFail();

                    $this->ensureBookingSlotIsAvailable(
                        $booking['shop_id'],
                        $booking['barber_id'],
                        $booking['booking_date'],
                        $booking['booking_time']
                    );

                    $customer = Customer::query()->firstOrCreate([
                        'name' => $validated['customer_name'],
                        'phone' => $validated['customer_phone'],
                    ]);

                    $bookingIds = [];

                    foreach ($services as $service) {
                        $customerBooking = Booking::query()->create([
                            'customer_id' => $customer->customer_id,
                            'service_id' => $service->service_id,
                            'barber_id' => $booking['barber_id'],
                            'booking_date' => $booking['booking_date'],
                            'time_slot' => $booking['booking_time'],
                            'status' => 'pending',
                            'booking_code' => $booking['booking_code'],
                        ]);

                        $bookingIds[] = $customerBooking->booking_id;
                    }

                    return $bookingIds;
                }
            );
        } catch (ValidationException $exception) {
            return redirect()
                ->route('booking.schedule', $shop)
                ->withErrors($exception->errors())
                ->withInput([
                    'barber_id' => $booking['barber_id'],
                    'booking_date' => $booking['booking_date'],
                    'booking_time' => $booking['booking_time'],
                ]);
        } finally {
            $tenantContext->clear();
        }

        session(['booking' => $booking]);

        return redirect()->route('booking.success', $shop);
    }

    private function ensureBookingSlotIsAvailable(
        int $shopId,
        int $barberId,
        string $bookingDate,
        string $bookingTime
    ): void {
        $slotIsTaken = Booking::withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $shopId)
            ->where('barber_id', $barberId)
            ->whereDate('booking_date', $bookingDate)
            ->where('time_slot', $bookingTime)
            ->where('status', '!=', 'cancelled')
            ->exists();

        if ($slotIsTaken) {
            throw ValidationException::withMessages([
                'booking_time' => 'Jadwal ini sudah dipesan. Silakan pilih tanggal atau jam lain.',
            ]);
        }
    }

    // BOOKING BERHASIL
    public function success($shop)
    {
        $barbershop = GoBarberShop::where('go_barbershop_id', $shop)
            ->firstOrFail();

        $booking = session('booking');

        if (
            ! $booking ||
            ($booking['shop_id'] ?? null) != $barbershop->go_barbershop_id ||
            empty($booking['booking_id']) ||
            empty($booking['booking_code']) ||
            empty($booking['service_ids'])
        ) {
            return redirect()->route('booking', $shop);
        }

        $services = app(PublicCatalogQuery::class)
            ->forBarbershop($barbershop)['services']
            ->whereIn('service_id', $booking['service_ids'])
            ->values();

        $total = $services->sum('price');

        return view('booking-barber.success', compact(
            'barbershop',
            'booking',
            'services',
            'total'
        ));
    }

    // SIMULASI PEMBAYARAN GAGAL
    public function paymentFailed($shop)
    {
        $barbershop = GoBarberShop::where('go_barbershop_id', $shop)
            ->firstOrFail();

        $booking = session('booking');

        if (
            ! $booking ||
            ($booking['shop_id'] ?? null) != $barbershop->go_barbershop_id ||
            empty($booking['barber_id']) ||
            empty($booking['service_ids'])
        ) {
            return redirect()->route('booking', $shop)
                ->with('error', 'Data booking tidak ditemukan. Silakan ulangi booking.');
        }

        $booking['payment_status'] = 'gagal';
        $booking['reservation_status'] = 'pembayaran_gagal';

        session(['booking' => $booking]);

        return redirect()->route('booking.failed', $shop);
    }

    // HALAMAN PEMBAYARAN GAGAL
    public function failed($shop)
    {
        $barbershop = GoBarberShop::where('go_barbershop_id', $shop)
            ->firstOrFail();

        $booking = session('booking');

        if (
            ! $booking ||
            ($booking['shop_id'] ?? null) != $barbershop->go_barbershop_id ||
            empty($booking['service_ids'])
        ) {
            return redirect()->route('booking', $shop)
                ->with('error', 'Data booking tidak ditemukan. Silakan mulai booking kembali.');
        }

        $services = app(PublicCatalogQuery::class)
            ->forBarbershop($barbershop)['services']
            ->whereIn('service_id', $booking['service_ids'])
            ->values();

        $total = $services->sum('price');

        return view('booking-barber.failed', compact(
            'barbershop',
            'booking',
            'services',
            'total'
        ));
    }
}
