<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Admin;
use App\Models\Barber;
use App\Models\BarberSchedule;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\GoBarberShop;
use App\Models\Owner;
use App\Models\Service;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicBookingApiControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_receives_available_slots_at_fifteen_minute_intervals(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());

        $this->getJson($this->availabilityUrl($catalog, $date->toDateString()))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.duration_minutes', 30)
            ->assertJsonPath('data.slots', [
                ['start_time' => '09:00', 'end_time' => '09:30'],
                ['start_time' => '09:15', 'end_time' => '09:45'],
                ['start_time' => '09:30', 'end_time' => '10:00'],
                ['start_time' => '09:45', 'end_time' => '10:15'],
                ['start_time' => '10:00', 'end_time' => '10:30'],
                ['start_time' => '10:15', 'end_time' => '10:45'],
                ['start_time' => '10:30', 'end_time' => '11:00'],
            ]);
    }

    public function test_slot_generation_never_exceeds_the_active_working_shift(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog(
            $date->toDateString(),
            shiftStart: '09:00:00',
            shiftEnd: '10:00:00'
        );

        $this->getJson($this->availabilityUrl($catalog, $date->toDateString()))
            ->assertOk()
            ->assertJsonPath('data.slots', [
                ['start_time' => '09:00', 'end_time' => '09:30'],
                ['start_time' => '09:15', 'end_time' => '09:45'],
                ['start_time' => '09:30', 'end_time' => '10:00'],
            ]);
    }

    public function test_slot_end_time_uses_the_selected_service_duration(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog(
            $date->toDateString(),
            duration: 45
        );

        $this->getJson($this->availabilityUrl($catalog, $date->toDateString()))
            ->assertOk()
            ->assertJsonPath('data.duration_minutes', 45)
            ->assertJsonPath('data.slots.0', [
                'start_time' => '09:00',
                'end_time' => '09:45',
            ]);
    }

    public function test_inactive_working_schedule_produces_no_slots(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog(
            $date->toDateString(),
            scheduleActive: false
        );

        $this->getJson($this->availabilityUrl($catalog, $date->toDateString()))
            ->assertOk()
            ->assertJsonPath('data.slots', []);
    }

    public function test_pending_bookings_hide_overlapping_slots_but_allow_adjacent_slots(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());
        $this->createBooking(
            $catalog,
            $date->toDateString(),
            '09:00',
            '09:45',
            'pending'
        );

        $response = $this->getJson(
            $this->availabilityUrl($catalog, $date->toDateString())
        )->assertOk();

        $this->assertSame(
            [
                ['start_time' => '09:45', 'end_time' => '10:15'],
                ['start_time' => '10:00', 'end_time' => '10:30'],
                ['start_time' => '10:15', 'end_time' => '10:45'],
                ['start_time' => '10:30', 'end_time' => '11:00'],
            ],
            $response->json('data.slots')
        );
    }

    public function test_confirmed_bookings_hold_their_time_range(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());
        $this->createBooking(
            $catalog,
            $date->toDateString(),
            '09:00',
            '09:30',
            'confirmed'
        );

        $response = $this->getJson(
            $this->availabilityUrl($catalog, $date->toDateString())
        )->assertOk();

        $this->assertSame(
            [
                ['start_time' => '09:30', 'end_time' => '10:00'],
                ['start_time' => '09:45', 'end_time' => '10:15'],
                ['start_time' => '10:00', 'end_time' => '10:30'],
                ['start_time' => '10:15', 'end_time' => '10:45'],
                ['start_time' => '10:30', 'end_time' => '11:00'],
            ],
            $response->json('data.slots')
        );
    }

    public function test_cancelled_bookings_do_not_hold_their_time_range(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());
        $this->createBooking(
            $catalog,
            $date->toDateString(),
            '09:00',
            '09:30',
            'cancelled'
        );

        $this->getJson($this->availabilityUrl($catalog, $date->toDateString()))
            ->assertOk()
            ->assertJsonPath('data.slots.0', [
                'start_time' => '09:00',
                'end_time' => '09:30',
            ]);
    }

    public function test_overlapping_reservation_returns_conflict_without_creating_records(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());
        $this->createBooking(
            $catalog,
            $date->toDateString(),
            '09:00',
            '09:45',
            'confirmed'
        );

        $this->postJson(
            $this->bookingsUrl($catalog['shop']->go_barbershop_id),
            $this->bookingPayload($catalog, $date->toDateString(), [
                'start_time' => '09:30',
            ])
        )
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_reservation_that_exceeds_the_shift_returns_422(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog(
            $date->toDateString(),
            shiftStart: '09:00:00',
            shiftEnd: '10:00:00'
        );

        $this->postJson(
            $this->bookingsUrl($catalog['shop']->go_barbershop_id),
            $this->bookingPayload($catalog, $date->toDateString(), [
                'start_time' => '09:45',
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['start_time']);

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_reservation_not_aligned_to_availability_interval_returns_422(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());

        $this->postJson(
            $this->bookingsUrl($catalog['shop']->go_barbershop_id),
            $this->bookingPayload($catalog, $date->toDateString(), [
                'start_time' => '09:10',
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['start_time']);

        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_booking_on_an_inactive_shift_is_rejected_without_creating_records(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog(
            $date->toDateString(),
            scheduleActive: false
        );

        $this->getJson(
            $this->availabilityUrl($catalog, $date->toDateString())
        )
            ->assertOk()
            ->assertJsonPath('data.slots', []);

        $this->postJson(
            $this->bookingsUrl($catalog['shop']->go_barbershop_id),
            $this->bookingPayload($catalog, $date->toDateString())
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['start_time'])
            ->assertJsonPath(
                'errors.start_time.0',
                'Slot tidak sesuai dengan shift aktif barber atau interval 15 menit. Muat ulang ketersediaan dan pilih slot yang tersedia.'
            );

        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_web_booking_schedule_accepts_a_slot_from_availability(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());
        $shopId = (int) $catalog['shop']->go_barbershop_id;
        $availability = $this->getJson(
            $this->availabilityUrl($catalog, $date->toDateString())
        )->assertOk()->json('data');
        $slot = $availability['slots'][0];

        $this->withSession([
            'booking' => [
                'shop_id' => $shopId,
                'service_ids' => [(int) $catalog['service']->service_id],
            ],
        ])
            ->from(route('booking.schedule', $shopId))
            ->post(route('booking.schedule.store', $shopId), [
                'barber_id' => $catalog['barber']->barber_id,
                'booking_date' => $date->toDateString(),
                'booking_time' => $slot['start_time'],
            ])
            ->assertRedirect(route('booking.payment', $shopId))
            ->assertSessionHas('booking.booking_time', $slot['start_time']);
    }

    public function test_web_booking_schedule_renders_availability_slot_picker(): void
    {
        $this->travelTo(
            CarbonImmutable::parse('2026-12-14 17:00:00', 'UTC')
        );
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());
        $shopId = (int) $catalog['shop']->go_barbershop_id;

        $this->withSession([
            'booking' => [
                'shop_id' => $shopId,
                'service_ids' => [(int) $catalog['service']->service_id],
            ],
        ])
            ->get(route('booking.schedule', $shopId))
            ->assertOk()
            ->assertSee('min="2026-12-14"', false)
            ->assertSee('const availabilityBaseUrl =', false)
            ->assertSee('fetch(url', false)
            ->assertDontSee('type="time"', false);
    }

    public function test_web_booking_schedule_rejects_slots_outside_or_without_an_active_shift(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $cases = [
            [
                'suffix' => 'OutsideShift',
                'scheduleActive' => true,
                'shiftEnd' => '10:00:00',
                'bookingTime' => '09:45',
            ],
            [
                'suffix' => 'InactiveShift',
                'scheduleActive' => false,
                'shiftEnd' => '11:00:00',
                'bookingTime' => '09:00',
            ],
        ];

        foreach ($cases as $case) {
            $catalog = $this->createCatalog(
                $date->toDateString(),
                suffix: $case['suffix'],
                shiftEnd: $case['shiftEnd'],
                scheduleActive: $case['scheduleActive']
            );
            $shopId = (int) $catalog['shop']->go_barbershop_id;

            $this->withSession([
                'booking' => [
                    'shop_id' => $shopId,
                    'service_ids' => [(int) $catalog['service']->service_id],
                ],
            ])
                ->from(route('booking.schedule', $shopId))
                ->post(route('booking.schedule.store', $shopId), [
                    'barber_id' => $catalog['barber']->barber_id,
                    'booking_date' => $date->toDateString(),
                    'booking_time' => $case['bookingTime'],
                ])
                ->assertRedirect(route('booking.schedule', $shopId))
                ->assertSessionHasErrors('booking_time');
        }

        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_barber_from_another_barbershop_returns_404(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());
        $otherCatalog = $this->createCatalog($date->toDateString(), 'Other');

        $this->postJson(
            $this->bookingsUrl($catalog['shop']->go_barbershop_id),
            $this->bookingPayload($catalog, $date->toDateString(), [
                'barber_id' => $otherCatalog['barber']->barber_id,
            ])
        )->assertNotFound();
    }

    public function test_service_from_another_barbershop_returns_404(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());
        $otherCatalog = $this->createCatalog($date->toDateString(), 'Other');

        $this->getJson($this->availabilityUrl(
            $catalog,
            $date->toDateString(),
            $otherCatalog['service']->service_id
        ))->assertNotFound();

        $this->postJson(
            $this->bookingsUrl($catalog['shop']->go_barbershop_id),
            $this->bookingPayload($catalog, $date->toDateString(), [
                'service_id' => $otherCatalog['service']->service_id,
            ])
        )->assertNotFound();
    }

    public function test_past_date_returns_422(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->subDay();
        $catalog = $this->createCatalog($date->toDateString());

        $this->getJson($this->availabilityUrl($catalog, $date->toDateString()))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date']);
    }

    public function test_date_validation_uses_jakarta_calendar_day(): void
    {
        $this->travelTo(
            CarbonImmutable::parse('2026-12-14 17:00:00', 'UTC')
        );
        $catalog = $this->createCatalog('2026-12-15');

        $this->getJson($this->availabilityUrl($catalog, '2026-12-14'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date']);
    }

    public function test_invalid_customer_name_returns_422(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());

        $this->postJson(
            $this->bookingsUrl($catalog['shop']->go_barbershop_id),
            $this->bookingPayload($catalog, $date->toDateString(), [
                'customer_name' => '',
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_name']);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_invalid_customer_whatsapp_returns_422(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());

        $this->postJson(
            $this->bookingsUrl($catalog['shop']->go_barbershop_id),
            $this->bookingPayload($catalog, $date->toDateString(), [
                'customer_whatsapp' => 'not-a-phone',
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_whatsapp']);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_request_cannot_choose_the_customer_id(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());

        $this->postJson(
            $this->bookingsUrl($catalog['shop']->go_barbershop_id),
            $this->bookingPayload($catalog, $date->toDateString(), [
                'customer_id' => 999,
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id']);

        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_guest_reservation_is_saved_with_pending_status_and_normalized_whatsapp(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());
        $availability = $this->getJson(
            $this->availabilityUrl($catalog, $date->toDateString())
        )->assertOk()->json('data');
        $selectedSlot = collect($availability['slots'])
            ->firstWhere('start_time', '09:15');
        $this->assertNotNull($selectedSlot);

        $response = $this->postJson(
            $this->bookingsUrl($catalog['shop']->go_barbershop_id),
            $this->bookingPayload($catalog, $date->toDateString(), [
                'start_time' => $selectedSlot['start_time'],
                'customer_whatsapp' => '+62 812-3456-7890',
            ])
        );

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.start_time', '09:15')
            ->assertJsonPath('data.end_time', '09:45')
            ->assertJsonPath('data.customer_name', 'Customer Test')
            ->assertJsonPath('data.customer_whatsapp', '6281234567890');
        $statusToken = $response->json('data.status_token');
        $this->assertSame(64, strlen($statusToken));
        $this->assertSame(1, preg_match('/\A[a-f0-9]{64}\z/', $statusToken));

        $this->assertDatabaseHas('customers', [
            'name' => 'Customer Test',
            'phone' => '6281234567890',
            'user_id' => null,
        ]);
        $booking = Booking::withoutGlobalScope('tenant')
            ->findOrFail($response->json('data.booking_id'));
        $customer = Customer::query()
            ->where('phone', '6281234567890')
            ->firstOrFail();

        $this->assertSame(
            $date->toDateString(),
            $booking->booking_date->toDateString()
        );
        $this->assertDatabaseHas('bookings', [
            'booking_id' => $booking->booking_id,
            'customer_id' => $customer->customer_id,
            'go_barbershop_id' => $catalog['shop']->go_barbershop_id,
            'barber_id' => $catalog['barber']->barber_id,
            'service_id' => $catalog['service']->service_id,
            'time_slot' => '09:15:00',
            'end_time' => '09:45:00',
            'status' => 'pending',
            'status_token_hash' => hash('sha256', $statusToken),
        ]);

        $owner = Owner::with('admin.user')
            ->findOrFail($catalog['shop']->owner_id);

        $this->actingAs($owner->admin->user)
            ->get(route('owner.booking'))
            ->assertOk()
            ->assertSee('Customer Test')
            ->assertSee('Barber Test');
    }

    public function test_guest_reads_latest_booking_status_only_with_its_access_token(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $catalog = $this->createCatalog($date->toDateString());
        $createResponse = $this->postJson(
            $this->bookingsUrl($catalog['shop']->go_barbershop_id),
            $this->bookingPayload($catalog, $date->toDateString())
        )->assertCreated();
        $bookingId = $createResponse->json('data.booking_id');
        $statusToken = $createResponse->json('data.status_token');
        $tenantContext = app(TenantContext::class);
        $tenantContext->set($catalog['shop']);

        try {
            Booking::query()
                ->whereKey($bookingId)
                ->update(['status' => 'confirmed']);
        } finally {
            $tenantContext->clear();
        }

        $this->getJson(
            "/api/bookings/{$bookingId}/status",
            ['Authorization' => 'Bearer '.$statusToken]
        )
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.booking_id', $bookingId)
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonMissingPath('data.customer_id')
            ->assertJsonMissingPath('data.customer_name')
            ->assertJsonMissingPath('data.customer_whatsapp');

        $this->getJson(
            "/api/bookings/{$bookingId}/status",
            ['Authorization' => 'Bearer '.str_repeat('0', 64)]
        )->assertNotFound();

        $this->getJson(
            '/api/bookings/'.($bookingId + 1).'/status',
            ['Authorization' => 'Bearer '.$statusToken]
        )->assertNotFound();
    }

    public function test_booking_for_one_barbershop_does_not_remove_another_shops_slots(): void
    {
        $date = CarbonImmutable::now(config('app.timezone'))->addDay();
        $firstCatalog = $this->createCatalog($date->toDateString(), 'First');
        $secondCatalog = $this->createCatalog($date->toDateString(), 'Second');
        $this->createBooking(
            $firstCatalog,
            $date->toDateString(),
            '09:00',
            '09:30',
            'pending'
        );

        $this->getJson(
            $this->availabilityUrl($secondCatalog, $date->toDateString())
        )
            ->assertOk()
            ->assertJsonPath('data.slots.0', [
                'start_time' => '09:00',
                'end_time' => '09:30',
            ]);
    }

    /**
     * @return array{shop: GoBarberShop, barber: Barber, service: Service}
     */
    private function createCatalog(
        string $date,
        string $suffix = 'Test',
        string $shiftStart = '09:00:00',
        string $shiftEnd = '11:00:00',
        bool $scheduleActive = true,
        int $duration = 30
    ): array {
        $user = User::factory()->create();
        $admin = Admin::query()->create([
            'user_id' => $user->user_id,
            'role' => 'owner',
        ]);
        $owner = Owner::query()->create([
            'admin_id' => $admin->admin_id,
            'nama_owners' => 'Owner '.$suffix.' '.$user->user_id,
            'email' => $user->email,
            'phone' => '081234567890',
        ]);
        $owner->subscriptions()->create([
            'plan' => 'monthly',
            'amount' => 0,
            'status' => 'active',
            'is_transition' => true,
            'starts_at' => now(),
            'ends_at' => now()->addDays(30),
        ]);
        $shop = GoBarberShop::query()->create([
            'owner_id' => $owner->owner_id,
            'barbershop_name' => 'Barbershop '.$suffix.' '.$user->user_id,
            'open_time' => '09:00:00',
            'close_time' => '18:00:00',
        ]);

        $tenantContext = app(TenantContext::class);
        $tenantContext->set($shop);

        try {
            $service = Service::query()->create([
                'service_name' => 'Service '.$suffix,
                'price' => 25000,
                'duration' => $duration,
                'is_available' => true,
            ]);
            $barber = Barber::query()->create([
                'barber_name' => 'Barber '.$suffix,
                'specialty' => 'Haircut',
            ]);
            BarberSchedule::query()->create([
                'barber_id' => $barber->barber_id,
                'day' => $this->dayName($date),
                'start_time' => $shiftStart,
                'end_time' => $shiftEnd,
                'status' => $scheduleActive,
            ]);
        } finally {
            $tenantContext->clear();
        }

        return [
            'shop' => $shop,
            'barber' => $barber,
            'service' => $service,
        ];
    }

    private function createBooking(
        array $catalog,
        string $date,
        string $startTime,
        string $endTime,
        string $status
    ): Booking {
        $tenantContext = app(TenantContext::class);
        $tenantContext->set($catalog['shop']);

        try {
            $customer = Customer::query()->create([
                'name' => 'Existing Customer',
                'phone' => '6281234567890',
            ]);

            return $customer->bookings()->create([
                'service_id' => $catalog['service']->service_id,
                'barber_id' => $catalog['barber']->barber_id,
                'booking_date' => $date,
                'time_slot' => $startTime.':00',
                'end_time' => $endTime.':00',
                'status' => $status,
            ]);
        } finally {
            $tenantContext->clear();
        }
    }

    private function availabilityUrl(
        array $catalog,
        string $date,
        ?int $serviceId = null
    ): string {
        return sprintf(
            '/api/barbershops/%d/barbers/%d/availability?date=%s&service_id=%d',
            $catalog['shop']->go_barbershop_id,
            $catalog['barber']->barber_id,
            $date,
            $serviceId ?? $catalog['service']->service_id
        );
    }

    private function bookingsUrl(int $barbershopId): string
    {
        return "/api/barbershops/{$barbershopId}/bookings";
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function bookingPayload(
        array $catalog,
        string $date,
        array $overrides = []
    ): array {
        return array_merge([
            'service_id' => $catalog['service']->service_id,
            'barber_id' => $catalog['barber']->barber_id,
            'date' => $date,
            'start_time' => '09:00',
            'customer_name' => 'Customer Test',
            'customer_whatsapp' => '081234567890',
        ], $overrides);
    }

    private function dayName(string $date): string
    {
        return [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ][CarbonImmutable::parse($date, config('app.timezone'))->isoWeekday()];
    }
}
