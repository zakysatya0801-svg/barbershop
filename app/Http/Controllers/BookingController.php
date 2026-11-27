<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\GoBarberShop;
use App\Modules\Catalog\Services\PublicCatalogQuery;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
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
            'service_ids' => ['required', 'array', 'min:1'],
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
    public function storeSchedule(Request $request, $shop)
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
            'booking_date' => ['required', 'date', 'after_or_equal:today'],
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
    public function confirmPayment(Request $request, $shop)
    {
        $barbershop = GoBarberShop::where('go_barbershop_id', $shop)
            ->firstOrFail();

        $booking = session('booking');

        if (
            ! $booking ||
            ($booking['shop_id'] ?? null) != $barbershop->go_barbershop_id ||
            empty($booking['barber_id']) ||
            empty($booking['service_ids']) ||
            empty($booking['booking_date']) ||
            empty($booking['booking_time'])
        ) {
            return redirect()->route('booking', $shop)
                ->with('error', 'Data booking tidak lengkap. Silakan ulangi booking.');
        }

        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:20'],
        ], [
            'customer_name.required' => 'Nama customer wajib diisi.',
            'customer_name.string' => 'Nama customer harus berupa teks.',
            'customer_name.max' => 'Nama customer maksimal 255 karakter.',
            'customer_phone.required' => 'Nomor HP customer wajib diisi.',
            'customer_phone.string' => 'Nomor HP customer harus berupa teks.',
            'customer_phone.max' => 'Nomor HP maksimal 20 karakter.',
        ]);

        if (! empty($booking['booking_ids'])) {
            return redirect()->route('booking.success', $shop);
        }

        $catalog = app(PublicCatalogQuery::class)
            ->forBarbershop($barbershop);
        $services = $catalog['services']
            ->whereIn('service_id', $booking['service_ids'])
            ->where('is_available', true)
            ->values();

        if ($services->count() !== count($booking['service_ids'])) {
            return redirect()->route('booking', $shop)
                ->with('error', 'Data layanan tidak ditemukan. Silakan pilih kembali.');
        }

        $barber = $catalog['barbers']->firstWhere(
            'barber_id',
            $booking['barber_id']
        );

        if (! $barber) {
            return redirect()->route('booking.schedule', $shop)
                ->with('error', 'Barber tidak ditemukan. Silakan pilih kembali.');
        }

        // Ini masih simulasi, belum terhubung payment gateway.
        $booking['booking_code'] = $booking['booking_code']
            ?? 'GB-'.strtoupper(bin2hex(random_bytes(4)));

        $booking['payment_status'] = 'simulasi';
        $booking['reservation_status'] = 'menunggu_verifikasi';

        $tenantContext = app(TenantContext::class);
        $tenantContext->set($barbershop);

        try {
            $booking['booking_ids'] = DB::transaction(
                function () use ($validated, $booking, $services): array {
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
                        ]);

                        $bookingIds[] = $customerBooking->booking_id;
                    }

                    return $bookingIds;
                }
            );
        } finally {
            $tenantContext->clear();
        }

        session(['booking' => $booking]);

        return redirect()->route('booking.success', $shop);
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
