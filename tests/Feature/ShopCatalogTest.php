<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Barber;
use App\Models\BarberSchedule;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\GoBarberShop;
use App\Models\Owner;
use App\Models\OwnerSubscription;
use App\Models\Service;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_shop_explore_includes_services_without_an_active_tenant(): void
    {
        $shop = $this->createShopWithCatalog();

        $this->get(route('shops.explore'))
            ->assertOk()
            ->assertSee($shop->barbershop_name)
            ->assertSee('Rp100.000');
    }

    public function test_shop_detail_hides_navigation_while_explore_keeps_it(): void
    {
        $shop = $this->createShopWithCatalog();

        $this->get(route('shops.explore'))
            ->assertOk()
            ->assertSee('<header class="site-header">', false)
            ->assertDontSee('href="'.route('login').'">Cek Reservasi</a>', false)
            ->assertDontSee('href="'.route('login').'">Bantuan</a>', false)
            ->assertDontSee('href="'.route('login').'">Dashboard</a>', false);

        $this->get(route('shops.show', $shop->go_barbershop_id))
            ->assertOk()
            ->assertDontSee('<header class="site-header">', false)
            ->assertDontSee('href="'.route('login').'">Cek Reservasi</a>', false)
            ->assertDontSee('href="'.route('login').'">Bantuan</a>', false)
            ->assertDontSee('href="'.route('login').'">Dashboard</a>', false);
    }

    public function test_shop_detail_includes_services_and_barbers_without_an_active_tenant(): void
    {
        $shop = $this->createShopWithCatalog();

        $this->get(route('shops.show', $shop->go_barbershop_id))
            ->assertOk()
            ->assertSeeInOrder([
                '<main class="page-main">',
                '<div class="shop-detail">',
                '<section class="shop-hero">',
                '</main>',
            ], false)
            ->assertSee('Potong Rambut')
            ->assertSee('Barber Test')
            ->assertDontSee('Barber Barbershop')
            ->assertSee(route('booking', $shop->go_barbershop_id), false);
    }

    public function test_expired_shop_does_not_offer_booking_links_in_catalog_or_detail(): void
    {
        $shop = $this->createShopWithCatalog();
        $shop->owner->subscriptions()->update([
            'ends_at' => now()->subSecond(),
        ]);
        $bookingUrl = route('booking', $shop->go_barbershop_id);

        $this->get(route('shops.explore'))
            ->assertOk()
            ->assertSee($shop->barbershop_name)
            ->assertDontSee($bookingUrl, false)
            ->assertSee('Booking sementara tidak tersedia');

        $this->get(route('shops.show', $shop->go_barbershop_id))
            ->assertOk()
            ->assertDontSee($bookingUrl, false)
            ->assertSee('Barbershop ini belum dapat menerima booking online saat ini.');
    }

    public function test_shop_photo_uses_the_same_url_in_explore_and_detail_pages(): void
    {
        $shop = $this->createShopWithCatalog();
        $shop->update(['photo' => 'barbershops/shop-photo.jpg']);
        $photoUrl = $shop->fresh()->photo_url;

        $this->get(route('shops.explore'))
            ->assertOk()
            ->assertSee($photoUrl, false);

        $this->get(route('shops.show', $shop->go_barbershop_id))
            ->assertOk()
            ->assertSee($photoUrl, false);
    }

    public function test_shop_explore_and_detail_display_and_filter_by_the_typed_location(): void
    {
        $shop = $this->createShopWithCatalog();
        $locationText = 'Jl. Sudirman No. 10, Jakarta Selatan';
        $shop->update(['location_text' => $locationText]);

        $this->get(route('shops.explore'))
            ->assertOk()
            ->assertSee($locationText);

        $this->get(route('shops.show', $shop->go_barbershop_id))
            ->assertOk()
            ->assertSee($locationText);

        $this->get(route('shops.explore', ['city' => $locationText]))
            ->assertOk()
            ->assertSee($shop->barbershop_name);
    }

    public function test_booking_service_selection_uses_the_selected_shop_catalog(): void
    {
        $shop = $this->createShopWithCatalog();

        $this->get(route('booking', $shop->go_barbershop_id))
            ->assertOk()
            ->assertSee('Potong Rambut')
            ->assertSee('type="radio"', false)
            ->assertDontSee('type="checkbox"', false);
    }

    public function test_customer_can_reach_payment_after_selecting_a_service_barber_and_schedule(): void
    {
        $shop = $this->createShopWithCatalog();
        $service = Service::withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $shop->go_barbershop_id)
            ->firstOrFail();
        $barber = Barber::withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $shop->go_barbershop_id)
            ->firstOrFail();
        $date = CarbonImmutable::now(config('app.timezone'))
            ->addDay()
            ->toDateString();
        BarberSchedule::query()->create([
            'barber_id' => $barber->barber_id,
            'day' => $this->dayName($date),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'status' => true,
        ]);

        $response = $this->post(
            route('booking.services.store', $shop->go_barbershop_id),
            ['service_ids' => [$service->service_id]]
        );

        $response->assertRedirectToRoute(
            'booking.schedule',
            $shop->go_barbershop_id
        )
            ->assertSessionHas('booking.shop_id', $shop->go_barbershop_id)
            ->assertSessionHas('booking.service_ids', [$service->service_id]);

        $this->get(route('booking.schedule', $shop->go_barbershop_id))
            ->assertOk()
            ->assertSee('Pilih Barber & Jadwal', false);

        $availability = $this->getJson(
            "/api/barbershops/{$shop->go_barbershop_id}/barbers/{$barber->barber_id}/availability"
            .'?date='.$date.'&service_id='.$service->service_id
        )->assertOk()->json('data');
        $slot = $availability['slots'][0];

        $this->post(
            route('booking.schedule.store', $shop->go_barbershop_id),
            [
                'barber_id' => $barber->barber_id,
                'booking_date' => $date,
                'booking_time' => $slot['start_time'],
            ]
        )->assertRedirectToRoute(
            'booking.payment',
            $shop->go_barbershop_id
        );

        $this->get(route('booking.payment', $shop->go_barbershop_id))
            ->assertOk()
            ->assertSee('Pembayaran Reservasi')
            ->assertSee('Potong Rambut')
            ->assertSee('name="customer_name"', false)
            ->assertSee('name="customer_whatsapp"', false);
    }

    public function test_web_checkout_persists_booking_and_owner_can_see_it(): void
    {
        $shop = $this->createShopWithCatalog();
        $service = Service::withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $shop->go_barbershop_id)
            ->firstOrFail();
        $barber = Barber::withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $shop->go_barbershop_id)
            ->firstOrFail();
        $date = CarbonImmutable::now(config('app.timezone'))
            ->addDay()
            ->toDateString();

        BarberSchedule::query()->create([
            'barber_id' => $barber->barber_id,
            'day' => $this->dayName($date),
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'status' => true,
        ]);

        $payload = [
            'customer_name' => 'Customer Web',
            'customer_whatsapp' => '081234567890',
        ];

        $this->withSession([
            'booking' => [
                'shop_id' => $shop->go_barbershop_id,
                'service_ids' => [$service->service_id],
                'barber_id' => $barber->barber_id,
                'barber_name' => $barber->barber_name,
                'booking_date' => $date,
                'booking_time' => '10:00',
            ],
        ])
            ->post(
                route('booking.payment.confirm', $shop->go_barbershop_id),
                $payload
            )
            ->assertRedirectToRoute(
                'booking.success',
                $shop->go_barbershop_id
            )
            ->assertSessionHas('booking.booking_id')
            ->assertSessionHas('booking.reservation_status', 'pending');

        $this->post(
            route('booking.payment.confirm', $shop->go_barbershop_id),
            $payload
        )->assertRedirectToRoute(
            'booking.success',
            $shop->go_barbershop_id
        );
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('customers', 1);

        $customer = Customer::query()
            ->where('phone', '6281234567890')
            ->firstOrFail();

        $this->assertDatabaseHas('bookings', [
            'customer_id' => $customer->customer_id,
            'go_barbershop_id' => $shop->go_barbershop_id,
            'service_id' => $service->service_id,
            'barber_id' => $barber->barber_id,
            'time_slot' => '10:00:00',
            'end_time' => '10:30:00',
            'status' => 'pending',
        ]);
        $booking = Booking::withoutGlobalScope('tenant')
            ->where('customer_id', $customer->customer_id)
            ->firstOrFail();
        $this->assertSame(
            $date,
            CarbonImmutable::parse(
                (string) $booking->getRawOriginal('booking_date')
            )->toDateString()
        );

        $this->get(route('booking.success', $shop->go_barbershop_id))
            ->assertOk()
            ->assertSee('Customer Web')
            ->assertSee('081234567890');

        $owner = Owner::with('admin.user')
            ->findOrFail($shop->owner_id);

        $this->actingAs($owner->admin->user)
            ->get(route('owner.booking'))
            ->assertOk()
            ->assertSee('Customer Web')
            ->assertSee('Barber Test');
    }

    public function test_web_checkout_rejects_multiple_services_for_one_booking(): void
    {
        $shop = $this->createShopWithCatalog();
        $services = Service::withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $shop->go_barbershop_id)
            ->pluck('service_id')
            ->all();

        $this->post(
            route('booking.services.store', $shop->go_barbershop_id),
            ['service_ids' => [$services[0], $services[0] + 1]]
        )
            ->assertRedirect()
            ->assertSessionHasErrors('service_ids');
    }

    public function test_web_checkout_rejects_invalid_whatsapp_without_creating_records(): void
    {
        $shop = $this->createShopWithCatalog();
        $service = Service::withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $shop->go_barbershop_id)
            ->firstOrFail();
        $barber = Barber::withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $shop->go_barbershop_id)
            ->firstOrFail();

        $this->withSession([
            'booking' => [
                'shop_id' => $shop->go_barbershop_id,
                'service_ids' => [$service->service_id],
                'barber_id' => $barber->barber_id,
                'barber_name' => $barber->barber_name,
                'booking_date' => now()->addDay()->toDateString(),
                'booking_time' => '10:00',
            ],
        ])
            ->post(
                route('booking.payment.confirm', $shop->go_barbershop_id),
                [
                    'customer_name' => 'Customer Web',
                    'customer_whatsapp' => '12345',
                ]
            )
            ->assertRedirect()
            ->assertSessionHasErrors('customer_whatsapp');

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_web_checkout_rejects_a_slot_already_taken_by_mobile(): void
    {
        $shop = $this->createShopWithCatalog();
        $service = Service::withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $shop->go_barbershop_id)
            ->firstOrFail();
        $barber = Barber::withoutGlobalScope('tenant')
            ->where('go_barbershop_id', $shop->go_barbershop_id)
            ->firstOrFail();
        $date = CarbonImmutable::now(config('app.timezone'))
            ->addDay()
            ->toDateString();
        $tenantContext = app(TenantContext::class);
        $tenantContext->set($shop);

        try {
            BarberSchedule::query()->create([
                'barber_id' => $barber->barber_id,
                'day' => $this->dayName($date),
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'status' => true,
            ]);

            $customer = Customer::query()->create([
                'name' => 'Mobile Customer',
                'phone' => '6281234567890',
            ]);

            $customer->bookings()->create([
                'service_id' => $service->service_id,
                'barber_id' => $barber->barber_id,
                'booking_date' => $date,
                'time_slot' => '10:00:00',
                'end_time' => '10:30:00',
                'status' => 'pending',
            ]);
        } finally {
            $tenantContext->clear();
        }

        $this->withSession([
            'booking' => [
                'shop_id' => $shop->go_barbershop_id,
                'service_ids' => [$service->service_id],
                'barber_id' => $barber->barber_id,
                'barber_name' => $barber->barber_name,
                'booking_date' => $date,
                'booking_time' => '10:00',
            ],
        ])
            ->post(
                route('booking.payment.confirm', $shop->go_barbershop_id),
                [
                    'customer_name' => 'Web Customer',
                    'customer_whatsapp' => '081234567890',
                ]
            )
            ->assertRedirectToRoute(
                'booking.schedule',
                $shop->go_barbershop_id
            )
            ->assertSessionHasErrors('booking_time');

        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('customers', 1);

        $this->post(
            route('booking.schedule.store', $shop->go_barbershop_id),
            [
                'barber_id' => $barber->barber_id,
                'booking_date' => $date,
                'booking_time' => '10:30',
            ]
        )->assertRedirectToRoute('booking.payment', $shop->go_barbershop_id);

        $this->get(route('booking.payment', $shop->go_barbershop_id))
            ->assertOk()
            ->assertSee('value="Web Customer"', false)
            ->assertSee('value="081234567890"', false);
    }

    private function createShopWithCatalog(): GoBarberShop
    {
        $user = User::factory()->create();
        $admin = Admin::query()->create([
            'user_id' => $user->user_id,
            'role' => 'owner',
        ]);
        $owner = Owner::query()->create([
            'admin_id' => $admin->admin_id,
            'nama_owners' => 'Owner '.$user->user_id,
            'email' => $user->email,
            'phone' => '081234567890',
        ]);
        OwnerSubscription::query()->create([
            'owner_id' => $owner->owner_id,
            'plan' => 'monthly',
            'amount' => 0,
            'status' => 'active',
            'is_transition' => true,
            'starts_at' => now(),
            'ends_at' => now()->addDays(30),
        ]);
        $shop = GoBarberShop::query()->create([
            'owner_id' => $owner->owner_id,
            'barbershop_name' => 'Barbershop '.$user->user_id,
            'open_time' => '09:00:00',
            'close_time' => '18:00:00',
        ]);

        app(TenantContext::class)->set($shop);

        try {
            Service::query()->create([
                'service_name' => 'Potong Rambut',
                'price' => 100000,
                'duration' => 30,
            ]);
            Barber::query()->create([
                'barber_name' => 'Barber Test',
                'specialty' => 'Haircut',
            ]);
        } finally {
            app(TenantContext::class)->clear();
        }

        return $shop;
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
