<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Barber;
use App\Models\GoBarberShop;
use App\Models\Service;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $firstService = $this->createService($shop, 'Classic Haircut');
        $secondService = $this->createService($shop, 'Beard Trim');
        $barber = $this->createBarber($shop);

        $response = $this->actingAs($owner)
            ->withSession([
                'booking' => [
                    'shop_id' => $shop->go_barbershop_id,
                    'service_ids' => [
                        $firstService->service_id,
                        $secondService->service_id,
                    ],
                    'barber_id' => $barber->barber_id,
                    'barber_name' => $barber->barber_name,
                    'booking_date' => '2026-11-28 00:00:00',
                    'booking_time' => '10:30',
                ],
            ])
            ->post(route('booking.payment.confirm', $shop), [
                'customer_name' => 'Nabila Customer',
                'customer_phone' => '08123456789',
            ]);

        $response->assertRedirectToRoute('booking.success', $shop);

        $this->post(route('booking.payment.confirm', $shop), [
            'customer_name' => 'Nabila Customer',
            'customer_phone' => '08123456789',
        ])->assertRedirectToRoute('booking.success', $shop);

        $this->assertDatabaseHas('customers', [
            'name' => 'Nabila Customer',
            'phone' => '08123456789',
        ]);

        $this->assertDatabaseCount('bookings', 2);

        $this->assertDatabaseHas('bookings', [
            'go_barbershop_id' => $shop->go_barbershop_id,
            'service_id' => $firstService->service_id,
            'barber_id' => $barber->barber_id,
            'booking_date' => '2026-11-28 00:00:00',
            'time_slot' => '10:30',
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('bookings', [
            'go_barbershop_id' => $shop->go_barbershop_id,
            'service_id' => $secondService->service_id,
            'barber_id' => $barber->barber_id,
            'booking_date' => '2026-11-28 00:00:00',
            'time_slot' => '10:30',
            'status' => 'pending',
        ]);

        $this->get(route('owner.booking'))
            ->assertOk()
            ->assertSee('Nabila Customer')
            ->assertSee('08123456789')
            ->assertSee('Classic Haircut')
            ->assertSee('Beard Trim');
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
            ->assertSee('name="customer_phone"', false);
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
            'customer_phone' => 'Nomor HP customer wajib diisi.',
        ]);

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('bookings', 0);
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
}
