<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BookingSlotConflictException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Modules\Ordering\Services\BookingAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicBookingApiController extends Controller
{
    public function __construct(
        private readonly BookingAvailabilityService $bookingAvailability
    ) {}

    public function availability(
        Request $request,
        int $barbershopId,
        int $barberId
    ): JsonResponse {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'service_id' => ['required', 'integer', 'min:1'],
        ]);

        $data = $this->bookingAvailability->availableSlots(
            $barbershopId,
            $barberId,
            (int) $validated['service_id'],
            $validated['date']
        );

        return response()->json([
            'success' => true,
            'message' => 'Slot reservasi berhasil diambil.',
            'data' => $data,
        ]);
    }

    public function status(Request $request, int $bookingId): JsonResponse
    {
        $statusToken = $request->bearerToken();

        if (
            $statusToken === null
            || preg_match('/\A[a-f0-9]{64}\z/', $statusToken) !== 1
        ) {
            return $this->bookingNotFound();
        }

        $booking = Booking::withoutGlobalScope('tenant')
            ->whereKey($bookingId)
            ->where('status_token_hash', hash('sha256', $statusToken))
            ->first();

        if ($booking === null) {
            return $this->bookingNotFound();
        }

        return response()->json([
            'success' => true,
            'message' => 'Status booking berhasil diambil.',
            'data' => [
                'booking_id' => $booking->booking_id,
                'barbershop_id' => $booking->go_barbershop_id,
                'barber_id' => $booking->barber_id,
                'service_id' => $booking->service_id,
                'date' => $booking->booking_date->toDateString(),
                'start_time' => substr($booking->time_slot, 0, 5),
                'end_time' => $booking->end_time === null
                    ? null
                    : substr($booking->end_time, 0, 5),
                'status' => $booking->status,
            ],
        ]);
    }

    public function store(Request $request, int $barbershopId): JsonResponse
    {
        $validated = $request->validate([
            'service_id' => ['required', 'integer', 'min:1'],
            'barber_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_whatsapp' => [
                'required',
                'string',
                'max:30',
                'regex:/^\+?[0-9()\s.-]+$/',
            ],
            'customer_id' => ['prohibited'],
        ]);

        $statusToken = bin2hex(random_bytes(32));

        try {
            $booking = $this->bookingAvailability->createBooking(
                $barbershopId,
                (int) $validated['barber_id'],
                (int) $validated['service_id'],
                $validated['date'],
                $validated['start_time'],
                $validated['customer_name'],
                $validated['customer_whatsapp'],
                $statusToken
            );
        } catch (BookingSlotConflictException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
                'data' => null,
            ], 409);
        }

        $booking->load('customer');

        return response()->json([
            'success' => true,
            'message' => 'Reservasi berhasil dibuat.',
            'data' => [
                'booking_id' => $booking->booking_id,
                'barbershop_id' => $booking->go_barbershop_id,
                'barber_id' => $booking->barber_id,
                'service_id' => $booking->service_id,
                'date' => $booking->booking_date->toDateString(),
                'start_time' => substr($booking->time_slot, 0, 5),
                'end_time' => substr($booking->end_time, 0, 5),
                'status' => $booking->status,
                'status_token' => $statusToken,
                'customer_name' => $booking->customer->name,
                'customer_whatsapp' => $booking->customer->phone,
            ],
        ], 201);
    }

    private function bookingNotFound(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Booking tidak ditemukan atau token tidak valid.',
            'data' => null,
        ], 404);
    }
}
