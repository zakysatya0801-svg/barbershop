<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Barber;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\GoBarberShop;
use App\Models\Service;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Policies\Concerns\CreatesBarbershopPolicyData;
use Tests\TestCase;

class BookingControllerTest extends TestCase
{
    use CreatesBarbershopPolicyData;
    use RefreshDatabase;

    public function test_confirmed_booking_is_saved_and_visible_to_its_owner(): void
    {
        $owner = $this->createUserWithRole('owner');
        $shop = $this->createOwnedBarbershop($owner);
        $service = $this->createService($shop, 'Classic Haircut');
        $barber = $this->createBarber($shop);
        $bookingDate = CarbonImmutable::now(config('app.timezone'))->addDays(2);
        $this->createActiveSchedule($barber, $bookingDate->toDateString());

        $response = $this->actingAs($owner)
            ->withSession([
                'booking' => [
                    'shop_id' => $shop->go_barbershop_id,
                    'service_ids' => [$service->service_id],
                    'barber_id' => $barber->barber_id,
                    'barber_name' => $barber->barber_name,
                    'booking_date' => $bookingDate->toDateString(),
                    'booking_time' => '10:30',
                ],
            ])
            ->post(route('booking.payment.confirm', $shop), [
                'customer_name' => 'Nabila Customer',
                'customer_whatsapp' => '+62 812-3456-7890',
            ]);

        $response->assertRedirectToRoute('booking.success', $shop);

        $bookingCode = DB::table('bookings')
            ->value('booking_code');

        $this->assertNotEmpty($bookingCode);

        $this->post(route('booking.payment.confirm', $shop), [
            'customer_name' => 'Nabila Customer',
            'customer_whatsapp' => '+62 812-3456-7890',
        ])->assertRedirectToRoute('booking.success', $shop);

        $this->assertDatabaseHas('customers', [
            'name' => 'Nabila Customer',
            'phone' => '6281234567890',
        ]);

        $this->assertDatabaseCount('bookings', 1);

        $this->assertDatabaseHas('bookings', [
            'go_barbershop_id' => $shop->go_barbershop_id,
            'service_id' => $service->service_id,
            'barber_id' => $barber->barber_id,
            'booking_date' => $bookingDate->toDateString().' 00:00:00',
            'time_slot' => '10:30:00',
            'status' => 'pending',
            'booking_code' => $bookingCode,
        ]);

        $this->get(route('owner.booking'))
            ->assertOk()
            ->assertSee('Nabila Customer')
            ->assertSee('6281234567890')
            ->assertSee('Classic Haircut')
            ->assertSee($bookingCode);
    }

    public function test_payment_page_requests_customer_contact_details(): void
    {
        $owner = $this->createUserWithRole('owner');
        $shop = $this->createOwnedBarbershop($owner);
        $service = $this->createService($shop, 'Classic Haircut');
        $barber = $this->createBarber($shop);

        $this->withSession([
            'booking' => [
                'shop_id' => $shop->go_barbershop_id,
                'service_ids' => [$service->service_id],
                'barber_id' => $barber->barber_id,
                'barber_name' => $barber->barber_name,
                'booking_date' => '2026-11-28',
                'booking_time' => '10:30',
            ],
        ])->get(route('booking.payment', $shop))
            ->assertOk()
            ->assertSee('name="customer_name"', false)
            ->assertSee('name="customer_whatsapp"', false);
    }

    public function test_web_checkout_persists_booking_code_for_reservation_lookup(): void
    {
        $owner = $this->createUserWithRole('owner');
        $shop = $this->createOwnedBarbershop($owner);
        $service = $this->createService($shop, 'Classic Haircut');
        $barber = $this->createBarber($shop);
        $bookingDate = CarbonImmutable::now(config('app.timezone'))->addDays(2);
        $this->createActiveSchedule($barber, $bookingDate->toDateString());

        $this->withSession([
            'booking' => [
                'shop_id' => $shop->go_barbershop_id,
                'service_ids' => [$service->service_id],
                'barber_id' => $barber->barber_id,
                'barber_name' => $barber->barber_name,
                'booking_date' => $bookingDate->toDateString(),
                'booking_time' => '10:30',
            ],
        ])->post(route('booking.payment.confirm', $shop), [
            'customer_name' => 'Nabila Customer',
            'customer_whatsapp' => '+62 812-3456-7890',
        ])->assertRedirectToRoute('booking.success', $shop);

        $bookingCode = DB::table('bookings')
            ->where('go_barbershop_id', $shop->go_barbershop_id)
            ->value('booking_code');

        $this->assertNotEmpty($bookingCode);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseHas('bookings', [
            'go_barbershop_id' => $shop->go_barbershop_id,
            'service_id' => $service->service_id,
            'booking_code' => $bookingCode,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('customers', [
            'name' => 'Nabila Customer',
            'phone' => '6281234567890',
        ]);

        $this->post(route('booking.reservation.lookup'), [
            'booking_code' => $bookingCode,
        ])->assertRedirectToRoute('booking.reservation');

        $this->get(route('booking.reservation'))
            ->assertOk()
            ->assertSee($bookingCode)
            ->assertSee('Classic Haircut');
    }

    public function test_schedule_selection_rejects_an_already_booked_barber_slot(): void
    {
        $owner = $this->createUserWithRole('owner');
        $shop = $this->createOwnedBarbershop($owner);
        $service = $this->createService($shop, 'Classic Haircut');
        $barber = $this->createBarber($shop);
        $bookingDate = now('Asia/Jakarta')->addDays(2)->toDateString();

        $this->createReservationGroup(
            $shop,
            [$service],
            $barber,
            'Existing Customer',
            '081111111111',
            'GB-EXISTING123',
            'pending',
            $bookingDate
        );
        $this->createActiveSchedule($barber, $bookingDate);

        $this->withSession([
            'booking' => [
                'shop_id' => $shop->go_barbershop_id,
                'service_ids' => [$service->service_id],
            ],
        ])->post(route('booking.schedule.store', $shop), [
            'barber_id' => $barber->barber_id,
            'booking_date' => $bookingDate,
            'booking_time' => '10:30',
        ])->assertSessionHasErrors([
            'booking_time' => 'Slot tidak tersedia pada shift aktif barber untuk tanggal ini. Pilih salah satu slot yang tersedia.',
        ]);
    }

    public function test_payment_confirmation_rechecks_the_slot_before_creating_a_booking(): void
    {
        $owner = $this->createUserWithRole('owner');
        $shop = $this->createOwnedBarbershop($owner);
        $service = $this->createService($shop, 'Classic Haircut');
        $barber = $this->createBarber($shop);
        $bookingDate = now('Asia/Jakarta')->addDays(2)->toDateString();

        $this->createReservationGroup(
            $shop,
            [$service],
            $barber,
            'Existing Customer',
            '081111111111',
            'GB-EXISTING123',
            'pending',
            $bookingDate
        );
        $this->createActiveSchedule($barber, $bookingDate);

        $this->withSession([
            'booking' => [
                'shop_id' => $shop->go_barbershop_id,
                'service_ids' => [$service->service_id],
                'barber_id' => $barber->barber_id,
                'booking_date' => $bookingDate,
                'booking_time' => '10:30',
            ],
        ])->post(route('booking.payment.confirm', $shop), [
            'customer_name' => 'Another Customer',
            'customer_whatsapp' => '082222222222',
        ])->assertRedirectToRoute('booking.schedule', $shop)
            ->assertSessionHasErrors([
                'booking_time' => 'Slot reservasi sudah diambil. Silakan pilih waktu lain.',
            ]);

        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseMissing('customers', [
            'name' => 'Another Customer',
            'phone' => '628222222222',
        ]);
    }

    public function test_cancelled_booking_does_not_block_its_barber_slot(): void
    {
        $owner = $this->createUserWithRole('owner');
        $shop = $this->createOwnedBarbershop($owner);
        $service = $this->createService($shop, 'Classic Haircut');
        $barber = $this->createBarber($shop);
        $bookingDate = now('Asia/Jakarta')->addDays(2)->toDateString();

        $this->createReservationGroup(
            $shop,
            [$service],
            $barber,
            'Cancelled Customer',
            '081111111111',
            'GB-CANCELLED12',
            'cancelled',
            $bookingDate
        );
        $this->createActiveSchedule($barber, $bookingDate);

        $this->withSession([
            'booking' => [
                'shop_id' => $shop->go_barbershop_id,
                'service_ids' => [$service->service_id],
                'barber_id' => $barber->barber_id,
                'booking_date' => $bookingDate,
                'booking_time' => '10:30',
            ],
        ])->post(route('booking.payment.confirm', $shop), [
            'customer_name' => 'New Customer',
            'customer_whatsapp' => '082222222222',
        ])->assertRedirectToRoute('booking.success', $shop);

        $this->assertDatabaseCount('bookings', 2);
        $this->assertDatabaseHas('bookings', [
            'customer_id' => DB::table('customers')
                ->where('name', 'New Customer')
                ->value('customer_id'),
            'barber_id' => $barber->barber_id,
            'booking_date' => $bookingDate.' 00:00:00',
            'time_slot' => '10:30:00',
            'status' => 'pending',
        ]);
    }

    public function test_booking_without_customer_contact_is_rejected_without_writing_records(): void
    {
        $owner = $this->createUserWithRole('owner');
        $shop = $this->createOwnedBarbershop($owner);

        $response = $this->withSession([
            'booking' => [
                'shop_id' => $shop->go_barbershop_id,
                'service_ids' => [1],
                'barber_id' => 1,
                'booking_date' => '2026-11-28',
                'booking_time' => '10:30',
            ],
        ])->post(route('booking.payment.confirm', $shop), []);

        $response->assertSessionHasErrors([
            'customer_name' => 'Nama customer wajib diisi.',
            'customer_whatsapp' => 'Nomor WhatsApp customer wajib diisi.',
        ]);

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_customer_can_find_and_cancel_all_services_in_a_pending_booking(): void
    {
        $owner = $this->createUserWithRole('owner');
        $shop = $this->createOwnedBarbershop($owner);
        $services = [
            $this->createService($shop, 'Classic Haircut'),
            $this->createService($shop, 'Beard Trim'),
        ];
        $barber = $this->createBarber($shop);
        $bookingCode = 'GB-PENDING123';
        $bookingDate = now('Asia/Jakarta')->addDays(2)->toDateString();

        $this->createReservationGroup(
            $shop,
            $services,
            $barber,
            'Nabila Customer',
            '08123456789',
            $bookingCode,
            'pending',
            $bookingDate
        );

        $this->post(route('booking.reservation.lookup'), [
            'booking_code' => strtolower($bookingCode),
        ])->assertRedirectToRoute('booking.reservation');

        $this->get(route('booking.reservation'))
            ->assertOk()
            ->assertSee($bookingCode)
            ->assertSee('Classic Haircut')
            ->assertSee('Beard Trim')
            ->assertSee('name="cancellation_reason"', false)
            ->assertDontSee('name="customer_phone"', false);

        $this->post(route('booking.reservation.cancel'), [
            'booking_code' => $bookingCode,
            'cancellation_reason' => 'Jadwal saya berubah',
        ])->assertRedirectToRoute('booking.reservation')
            ->assertSessionHas('success', 'Booking berhasil dibatalkan.');

        $this->assertDatabaseCount('bookings', 2);
        $this->assertDatabaseHas('bookings', [
            'booking_code' => $bookingCode,
            'status' => 'cancelled',
            'cancellation_reason' => 'Jadwal saya berubah',
        ]);
        $this->assertDatabaseMissing('bookings', [
            'booking_code' => $bookingCode,
            'status' => 'pending',
        ]);

        $this->get(route('booking.reservation'))
            ->assertOk()
            ->assertSee('Booking berhasil dibatalkan.')
            ->assertSee('Dibatalkan');
    }

    public function test_customer_can_cancel_a_confirmed_booking_without_owner_approval(): void
    {
        $owner = $this->createUserWithRole('owner');
        $shop = $this->createOwnedBarbershop($owner);
        $service = $this->createService($shop, 'Classic Haircut');
        $secondService = $this->createService($shop, 'Beard Trim');
        $barber = $this->createBarber($shop);
        $bookingDate = now('Asia/Jakarta')->addDays(2)->toDateString();
        $bookingCode = 'GB-CONFIRMED1';
        $this->createReservationGroup(
            $shop,
            [$service, $secondService],
            $barber,
            'Customer Confirmed',
            '081111111111',
            $bookingCode,
            'confirmed',
            $bookingDate
        );

        $this->post(route('booking.reservation.cancel'), [
            'booking_code' => $bookingCode,
            'cancellation_reason' => 'Tidak jadi datang',
        ])->assertRedirectToRoute('booking.reservation')
            ->assertSessionHas('success', 'Booking berhasil dibatalkan.');

        $this->assertDatabaseHas('bookings', [
            'booking_code' => $bookingCode,
            'status' => 'cancelled',
            'cancellation_reason' => 'Tidak jadi datang',
        ]);
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_owner_can_confirm_then_complete_a_pending_booking(): void
    {
        $owner = $this->createUserWithRole('owner');
        $otherOwner = $this->createUserWithRole('owner');
        $this->createOwnedBarbershop($otherOwner);
        $shop = $this->createOwnedBarbershop($owner);
        $service = $this->createService($shop, 'Classic Haircut');
        $barber = $this->createBarber($shop);
        $bookingCode = 'GB-COMPLETE123';

        $this->createReservationGroup(
            $shop,
            [$service],
            $barber,
            'Customer Complete',
            '082222222222',
            $bookingCode,
            'pending',
            now('Asia/Jakarta')->addDays(2)->toDateString()
        );

        $bookingId = (int) DB::table('bookings')
            ->where('booking_code', $bookingCode)
            ->value('booking_id');

        $this->actingAs($otherOwner)->patch(
            route('owner.booking.status.update', $bookingId),
            ['status' => 'confirmed']
        )->assertNotFound();

        $this->assertDatabaseHas('bookings', [
            'booking_code' => $bookingCode,
            'status' => 'pending',
        ]);

        $this->actingAs($owner)->get(route('owner.booking'))
            ->assertOk()
            ->assertSee('Konfirmasi');

        $this->patch(route('owner.booking.status.update', $bookingId), [
            'status' => 'confirmed',
        ])
            ->assertRedirectToRoute('owner.booking')
            ->assertSessionHas('success', 'Status reservasi berhasil diperbarui.');

        $this->assertDatabaseHas('bookings', [
            'booking_code' => $bookingCode,
            'status' => 'confirmed',
        ]);

        $this->patch(route('owner.booking.status.update', $bookingId), [
            'status' => 'completed',
        ])
            ->assertRedirectToRoute('owner.booking')
            ->assertSessionHas('success', 'Status reservasi berhasil diperbarui.');

        $this->assertDatabaseHas('bookings', [
            'booking_code' => $bookingCode,
            'status' => 'completed',
        ]);
        $this->assertDatabaseMissing('bookings', [
            'booking_code' => $bookingCode,
            'status' => 'pending',
        ]);

        $this->post(route('booking.reservation.cancel'), [
            'booking_code' => $bookingCode,
            'cancellation_reason' => 'Tidak jadi datang',
        ])->assertRedirectToRoute('booking.reservation')
            ->assertSessionHasErrors('booking_code');
    }

    public function test_customer_cannot_find_a_booking_with_an_unknown_code(): void
    {
        $owner = $this->createUserWithRole('owner');
        $shop = $this->createOwnedBarbershop($owner);
        $service = $this->createService($shop, 'Private Haircut');
        $barber = $this->createBarber($shop);
        $bookingCode = 'GB-PRIVATE123';

        $this->createReservationGroup(
            $shop,
            [$service],
            $barber,
            'Private Customer',
            '083333333333',
            $bookingCode,
            'pending',
            now('Asia/Jakarta')->addDays(2)->toDateString()
        );

        $this->post(route('booking.reservation.lookup'), [
            'booking_code' => 'GB-UNKNOWN123',
        ])->assertRedirectToRoute('booking.reservation');

        $this->get(route('booking.reservation'))
            ->assertOk()
            ->assertSee('Reservasi tidak ditemukan.')
            ->assertDontSee($bookingCode)
            ->assertDontSee('Private Customer')
            ->assertDontSee('Private Haircut');
    }

    public function test_customer_can_cancel_a_pending_booking_even_after_its_schedule(): void
    {
        $owner = $this->createUserWithRole('owner');
        $shop = $this->createOwnedBarbershop($owner);
        $service = $this->createService($shop, 'Past Schedule Haircut');
        $barber = $this->createBarber($shop);
        $bookingCode = 'GB-PAST12345';

        $this->createReservationGroup(
            $shop,
            [$service],
            $barber,
            'Past Schedule Customer',
            '084444444444',
            $bookingCode,
            'pending',
            now('Asia/Jakarta')->subDays(2)->toDateString()
        );

        $this->post(route('booking.reservation.lookup'), [
            'booking_code' => $bookingCode,
        ])->assertRedirectToRoute('booking.reservation');

        $this->get(route('booking.reservation'))
            ->assertOk()
            ->assertSee('name="cancellation_reason"', false);

        $this->post(route('booking.reservation.cancel'), [
            'booking_code' => $bookingCode,
            'cancellation_reason' => 'Saya terlambat',
        ])->assertRedirectToRoute('booking.reservation')
            ->assertSessionHas('success', 'Booking berhasil dibatalkan.');

        $this->assertDatabaseHas('bookings', [
            'booking_code' => $bookingCode,
            'status' => 'cancelled',
        ]);
    }

    public function test_owner_can_confirm_then_complete_a_legacy_booking_without_a_booking_code(): void
    {
        $owner = $this->createUserWithRole('owner');
        $shop = $this->createOwnedBarbershop($owner);
        $service = $this->createService($shop, 'Legacy Haircut');
        $barber = $this->createBarber($shop);

        $this->createReservationGroup(
            $shop,
            [$service],
            $barber,
            'Legacy Customer',
            '085555555555',
            null,
            'pending',
            now('Asia/Jakarta')->addDays(1)->toDateString()
        );

        $bookingId = (int) DB::table('bookings')
            ->whereNull('booking_code')
            ->value('booking_id');

        $this->actingAs($owner)->patch(
            route('owner.booking.status.update', $bookingId),
            ['status' => 'confirmed']
        )->assertRedirectToRoute('owner.booking');

        $this->patch(
            route('owner.booking.status.update', $bookingId),
            ['status' => 'completed']
        )->assertRedirectToRoute('owner.booking');

        $this->assertDatabaseHas('bookings', [
            'booking_id' => $bookingId,
            'status' => 'completed',
        ]);
    }

    private function createService(GoBarberShop $shop, string $serviceName): Service
    {
        $tenantContext = app(TenantContext::class);
        $tenantContext->set($shop);

        try {
            return Service::query()->create([
                'service_name' => $serviceName,
                'price' => 50000,
                'duration' => 30,
                'is_available' => true,
            ]);
        } finally {
            $tenantContext->clear();
        }
    }

    private function createBarber(GoBarberShop $shop): Barber
    {
        $tenantContext = app(TenantContext::class);
        $tenantContext->set($shop);

        try {
            return Barber::query()->create([
                'barber_name' => 'Andi',
                'specialty' => 'Classic Haircut',
            ]);
        } finally {
            $tenantContext->clear();
        }
    }

    private function createActiveSchedule(Barber $barber, string $date): void
    {
        $day = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ][CarbonImmutable::parse($date, config('app.timezone'))->isoWeekday()];

        $barber->schedules()->create([
            'day' => $day,
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'status' => true,
        ]);
    }

    /**
     * @param  array<int, Service>  $services
     */
    private function createReservationGroup(
        GoBarberShop $shop,
        array $services,
        Barber $barber,
        string $customerName,
        string $customerPhone,
        ?string $bookingCode,
        string $status,
        string $bookingDate
    ): void {
        $customer = Customer::query()->create([
            'name' => $customerName,
            'phone' => $customerPhone,
        ]);
        $tenantContext = app(TenantContext::class);
        $tenantContext->set($shop);

        try {
            foreach ($services as $service) {
                Booking::query()->create([
                    'customer_id' => $customer->customer_id,
                    'service_id' => $service->service_id,
                    'barber_id' => $barber->barber_id,
                    'booking_date' => $bookingDate,
                    'time_slot' => '10:30',
                    'status' => $status,
                    'booking_code' => $bookingCode,
                ]);
            }
        } finally {
            $tenantContext->clear();
        }
    }
}
