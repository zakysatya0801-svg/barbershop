<?php

namespace Tests\Feature\Http\Controllers\Owner;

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

class BookingControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_confirm_booking_and_mobile_reads_updated_status(): void
    {
        $catalog = $this->createCatalog();
        $statusToken = str_repeat('a', 64);
        $booking = $this->createBooking(
            $catalog,
            'pending',
            $statusToken
        );

        $this->actingAs($catalog['user'])
            ->patch(route('owner.booking.status.update', $booking->booking_id), [
                'status' => 'confirmed',
                'owner_id' => $catalog['owner']->owner_id + 1,
                'go_barbershop_id' => $catalog['shop']->go_barbershop_id + 1,
            ])
            ->assertRedirectToRoute('owner.booking')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('bookings', [
            'booking_id' => $booking->booking_id,
            'go_barbershop_id' => $catalog['shop']->go_barbershop_id,
            'customer_id' => $booking->customer_id,
            'service_id' => $catalog['service']->service_id,
            'barber_id' => $catalog['barber']->barber_id,
            'booking_date' => $catalog['date'].' 00:00:00',
            'time_slot' => '09:00:00',
            'end_time' => '09:30:00',
            'status' => 'confirmed',
            'status_token_hash' => hash('sha256', $statusToken),
        ]);

        $this->getJson(
            "/api/bookings/{$booking->booking_id}/status",
            ['Authorization' => 'Bearer '.$statusToken]
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonMissingPath('data.customer_id')
            ->assertJsonMissingPath('data.customer_name')
            ->assertJsonMissingPath('data.customer_whatsapp');

        $this->getJson($this->availabilityUrl($catalog))
            ->assertOk()
            ->assertJsonPath('data.slots.0.start_time', '09:30');
    }

    public function test_owner_can_cancel_pending_booking_and_release_its_slot(): void
    {
        $catalog = $this->createCatalog();
        $booking = $this->createBooking($catalog, 'pending');

        $this->actingAs($catalog['user'])
            ->patch(route('owner.booking.status.update', $booking->booking_id), [
                'status' => 'cancelled',
            ])
            ->assertRedirectToRoute('owner.booking');

        $this->assertDatabaseHas('bookings', [
            'booking_id' => $booking->booking_id,
            'status' => 'cancelled',
        ]);

        $this->getJson($this->availabilityUrl($catalog))
            ->assertOk()
            ->assertJsonPath('data.slots.0.start_time', '09:00');
    }

    public function test_owner_can_cancel_confirmed_booking(): void
    {
        $catalog = $this->createCatalog();
        $booking = $this->createBooking($catalog, 'confirmed');

        $this->actingAs($catalog['user'])
            ->patch(route('owner.booking.status.update', $booking->booking_id), [
                'status' => 'cancelled',
            ])
            ->assertRedirectToRoute('owner.booking');

        $this->assertDatabaseHas('bookings', [
            'booking_id' => $booking->booking_id,
            'status' => 'cancelled',
        ]);
    }

    public function test_owner_can_complete_confirmed_booking(): void
    {
        $catalog = $this->createCatalog();
        $booking = $this->createBooking($catalog, 'confirmed');

        $this->actingAs($catalog['user'])
            ->patch(route('owner.booking.status.update', $booking->booking_id), [
                'status' => 'completed',
            ])
            ->assertRedirectToRoute('owner.booking');

        $this->assertDatabaseHas('bookings', [
            'booking_id' => $booking->booking_id,
            'status' => 'completed',
        ]);
    }

    public function test_owner_cannot_update_another_owners_booking(): void
    {
        $catalog = $this->createCatalog('First');
        $otherCatalog = $this->createCatalog('Second');
        $booking = $this->createBooking($otherCatalog, 'pending');

        $this->actingAs($catalog['user'])
            ->patch(route('owner.booking.status.update', $booking->booking_id), [
                'status' => 'cancelled',
                'owner_id' => $otherCatalog['owner']->owner_id,
                'go_barbershop_id' => $otherCatalog['shop']->go_barbershop_id,
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('bookings', [
            'booking_id' => $booking->booking_id,
            'status' => 'pending',
        ]);
    }

    public function test_only_authenticated_owners_can_update_booking_status(): void
    {
        $catalog = $this->createCatalog();
        $booking = $this->createBooking($catalog, 'pending');
        $statusRoute = route(
            'owner.booking.status.update',
            $booking->booking_id
        );

        $this->patch($statusRoute, ['status' => 'cancelled'])
            ->assertRedirectToRoute('login');

        $this->actingAs(User::factory()->create())
            ->patch($statusRoute, ['status' => 'cancelled'])
            ->assertForbidden();

        $this->assertDatabaseHas('bookings', [
            'booking_id' => $booking->booking_id,
            'status' => 'pending',
        ]);
    }

    public function test_owner_cannot_apply_invalid_status_transitions(): void
    {
        $catalog = $this->createCatalog();
        $invalidTransitions = [
            ['pending', 'completed'],
            ['confirmed', 'pending'],
            ['completed', 'cancelled'],
            ['cancelled', 'confirmed'],
        ];

        foreach ($invalidTransitions as [$currentStatus, $targetStatus]) {
            $booking = $this->createBooking(
                $catalog,
                $currentStatus,
                $currentStatus.'-'.$targetStatus
            );

            $this->actingAs($catalog['user'])
                ->patch(route('owner.booking.status.update', $booking->booking_id), [
                    'status' => $targetStatus,
                ])
                ->assertSessionHasErrors('status');

            $this->assertDatabaseHas('bookings', [
                'booking_id' => $booking->booking_id,
                'status' => $currentStatus,
            ]);
        }
    }

    public function test_booking_list_shows_only_allowed_actions_with_csrf_tokens(): void
    {
        $catalog = $this->createCatalog();
        $this->createBooking($catalog, 'pending');
        $this->createBooking($catalog, 'confirmed');
        $this->createBooking($catalog, 'completed');
        $this->createBooking($catalog, 'cancelled');

        $response = $this->actingAs($catalog['user'])
            ->get(route('owner.booking'))
            ->assertOk()
            ->assertSee('Menunggu')
            ->assertSee('Dikonfirmasi')
            ->assertSee('Selesai')
            ->assertSee('Dibatalkan')
            ->assertSee('Konfirmasi')
            ->assertSee('Selesaikan')
            ->assertSee('Batalkan')
            ->assertSee('confirm(');

        $html = $response->getContent();

        $this->assertIsString($html);
        preg_match_all('/<form\b[^>]*>.*?<\/form>/s', $html, $forms);
        $statusForms = array_values(array_filter(
            $forms[0],
            fn (string $form): bool => str_contains(
                $form,
                'name="_method" value="PATCH"'
            )
        ));

        $this->assertCount(4, $statusForms);

        foreach ($statusForms as $form) {
            $this->assertStringContainsString('name="_token"', $form);
        }
    }

    /**
     * @return array{
     *     user: User,
     *     owner: Owner,
     *     shop: GoBarberShop,
     *     barber: Barber,
     *     service: Service,
     *     date: string
     * }
     */
    private function createCatalog(string $suffix = 'Test'): array
    {
        $date = CarbonImmutable::now(config('app.timezone'))
            ->addDay()
            ->toDateString();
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
                'service_name' => 'Service '.$suffix.' '.$user->user_id,
                'price' => 25000,
                'duration' => 30,
                'is_available' => true,
            ]);
            $barber = Barber::query()->create([
                'barber_name' => 'Barber '.$suffix.' '.$user->user_id,
                'specialty' => 'Haircut',
            ]);
            BarberSchedule::query()->create([
                'barber_id' => $barber->barber_id,
                'day' => $this->dayName($date),
                'start_time' => '09:00:00',
                'end_time' => '11:00:00',
                'status' => true,
            ]);
        } finally {
            $tenantContext->clear();
        }

        return [
            'user' => $user,
            'owner' => $owner,
            'shop' => $shop,
            'barber' => $barber,
            'service' => $service,
            'date' => $date,
        ];
    }

    private function createBooking(
        array $catalog,
        string $status,
        ?string $statusToken = null
    ): Booking {
        $tenantContext = app(TenantContext::class);
        $tenantContext->set($catalog['shop']);

        try {
            $customer = Customer::query()->create([
                'name' => 'Booking Customer',
                'phone' => '6281234567890',
            ]);
            $statusToken ??= 'owner-status-test-token-'.$customer->customer_id;

            return $customer->bookings()->create([
                'service_id' => $catalog['service']->service_id,
                'barber_id' => $catalog['barber']->barber_id,
                'booking_date' => $catalog['date'],
                'time_slot' => '09:00:00',
                'end_time' => '09:30:00',
                'status' => $status,
                'status_token_hash' => hash('sha256', $statusToken),
            ]);
        } finally {
            $tenantContext->clear();
        }
    }

    private function availabilityUrl(array $catalog): string
    {
        return sprintf(
            '/api/barbershops/%d/barbers/%d/availability?date=%s&service_id=%d',
            $catalog['shop']->go_barbershop_id,
            $catalog['barber']->barber_id,
            $catalog['date'],
            $catalog['service']->service_id
        );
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
