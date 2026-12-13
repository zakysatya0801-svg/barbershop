<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Admin;
use App\Models\Barber;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\GoBarberShop;
use App\Models\Owner;
use App\Models\Service;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OwnerManagementApiControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_manage_services_of_their_own_barbershop(): void
    {
        $catalog = $this->createCatalog();
        Sanctum::actingAs($catalog['user']);
        $shopId = $catalog['shop']->go_barbershop_id;

        $created = $this->postJson("/api/owner/barbershops/{$shopId}/services", [
            'service_name' => 'Cukur Premium',
            'price' => 50000,
            'duration' => 45,
            'description' => 'Termasuk pijat',
            'is_available' => true,
        ])->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.service_name', 'Cukur Premium');

        $serviceId = $created->json('data.service_id');
        $this->assertNotEmpty($serviceId);

        $this->getJson("/api/owner/barbershops/{$shopId}/services")
            ->assertOk()
            ->assertJsonPath('data.0.service_name', 'Cukur Premium');

        $this->putJson("/api/owner/barbershops/{$shopId}/services/{$serviceId}", [
            'price' => 60000,
            'is_available' => false,
        ])->assertOk()
            ->assertJsonPath('data.price', '60000.00')
            ->assertJsonPath('data.is_available', false);

        $this->deleteJson("/api/owner/barbershops/{$shopId}/services/{$serviceId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('services', ['service_id' => $serviceId]);
    }

    public function test_service_endpoints_reject_other_owner_and_guests(): void
    {
        $catalog = $this->createCatalog();
        $other = $this->createCatalog('Other');
        $shopId = $catalog['shop']->go_barbershop_id;

        $this->getJson("/api/owner/barbershops/{$shopId}/services")
            ->assertUnauthorized();

        Sanctum::actingAs($other['user']);

        $this->getJson("/api/owner/barbershops/{$shopId}/services")
            ->assertNotFound();

        $this->postJson("/api/owner/barbershops/{$shopId}/services", [
            'service_name' => 'Ilegal',
            'price' => 1000,
            'duration' => 10,
        ])->assertNotFound();

        $this->putJson("/api/owner/barbershops/{$shopId}/services/{$catalog['service']->service_id}", [
            'price' => 1,
        ])->assertNotFound();

        $this->deleteJson("/api/owner/barbershops/{$shopId}/services/{$catalog['service']->service_id}")
            ->assertNotFound();

        $this->assertDatabaseHas('services', [
            'service_id' => $catalog['service']->service_id,
            'price' => '25000.00',
        ]);
    }

    public function test_owner_can_manage_barbers_of_their_own_barbershop(): void
    {
        $catalog = $this->createCatalog();
        Sanctum::actingAs($catalog['user']);
        $shopId = $catalog['shop']->go_barbershop_id;

        $created = $this->postJson("/api/owner/barbershops/{$shopId}/barbers", [
            'barber_name' => 'Barber Baru',
            'specialty' => 'Fade',
        ])->assertCreated()
            ->assertJsonPath('data.barber_name', 'Barber Baru');

        $barberId = $created->json('data.barber_id');

        $this->putJson("/api/owner/barbershops/{$shopId}/barbers/{$barberId}", [
            'specialty' => 'Skin Fade',
        ])->assertOk()
            ->assertJsonPath('data.specialty', 'Skin Fade');

        $this->getJson("/api/owner/barbershops/{$shopId}/barbers")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->deleteJson("/api/owner/barbershops/{$shopId}/barbers/{$barberId}")
            ->assertOk();

        $this->assertDatabaseMissing('barbers', ['barber_id' => $barberId]);
    }

    public function test_barber_endpoints_reject_other_owner(): void
    {
        $catalog = $this->createCatalog();
        $other = $this->createCatalog('Other');
        Sanctum::actingAs($other['user']);
        $shopId = $catalog['shop']->go_barbershop_id;
        $barberId = $catalog['barber']->barber_id;

        $this->getJson("/api/owner/barbershops/{$shopId}/barbers")->assertNotFound();
        $this->putJson("/api/owner/barbershops/{$shopId}/barbers/{$barberId}", [
            'barber_name' => 'Dibajak',
        ])->assertNotFound();
        $this->deleteJson("/api/owner/barbershops/{$shopId}/barbers/{$barberId}")
            ->assertNotFound();

        $this->assertDatabaseHas('barbers', ['barber_id' => $barberId]);
    }

    public function test_owner_can_manage_barber_schedules_with_overlap_validation(): void
    {
        $catalog = $this->createCatalog();
        Sanctum::actingAs($catalog['user']);
        $shopId = $catalog['shop']->go_barbershop_id;
        $barberId = $catalog['barber']->barber_id;
        $url = "/api/owner/barbershops/{$shopId}/barbers/{$barberId}/schedules";

        $created = $this->postJson($url, [
            'day' => 'Senin',
            'start_time' => '13:00',
            'end_time' => '17:00',
            'status' => true,
        ])->assertCreated()
            ->assertJsonPath('data.day', 'Senin')
            ->assertJsonPath('data.start_time', '13:00');

        $scheduleId = $created->json('data.barber_schedule_id');

        // Jam selesai harus lebih besar dari jam mulai.
        $this->postJson($url, [
            'day' => 'Rabu',
            'start_time' => '10:00',
            'end_time' => '09:00',
            'status' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['end_time']);

        // Rentang yang bertabrakan dengan jadwal yang baru dibuat ditolak.
        $this->postJson($url, [
            'day' => 'Senin',
            'start_time' => '15:00',
            'end_time' => '18:00',
            'status' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['start_time']);

        $this->putJson("{$url}/{$scheduleId}", [
            'day' => 'Selasa',
            'start_time' => '08:00',
            'end_time' => '12:00',
            'status' => false,
        ])->assertOk()
            ->assertJsonPath('data.day', 'Selasa')
            ->assertJsonPath('data.status', false);

        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');

        $this->deleteJson("{$url}/{$scheduleId}")->assertOk();
        $this->assertDatabaseMissing('barber_schedules', [
            'barber_schedule_id' => $scheduleId,
        ]);
    }

    public function test_schedule_endpoints_reject_other_owner(): void
    {
        $catalog = $this->createCatalog();
        $other = $this->createCatalog('Other');
        Sanctum::actingAs($other['user']);
        $shopId = $catalog['shop']->go_barbershop_id;
        $barberId = $catalog['barber']->barber_id;

        $this->getJson("/api/owner/barbershops/{$shopId}/barbers/{$barberId}/schedules")
            ->assertNotFound();

        $this->postJson("/api/owner/barbershops/{$shopId}/barbers/{$barberId}/schedules", [
            'day' => 'Senin',
            'start_time' => '20:00',
            'end_time' => '21:00',
            'status' => true,
        ])->assertNotFound();
    }

    public function test_owner_can_list_and_transition_bookings_with_isolation(): void
    {
        $catalog = $this->createCatalog();
        $other = $this->createCatalog('Other');
        $booking = $this->createBookingRecord($catalog, 'pending');
        $otherBooking = $this->createBookingRecord($other, 'pending');

        Sanctum::actingAs($other['user']);

        $this->getJson('/api/owner/bookings')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.booking_id', $otherBooking->booking_id);

        $this->getJson("/api/owner/bookings/{$booking->booking_id}")
            ->assertNotFound();

        $this->patchJson("/api/owner/bookings/{$booking->booking_id}/status", [
            'status' => 'confirmed',
        ])->assertNotFound();

        Sanctum::actingAs($catalog['user']);

        $this->getJson('/api/owner/bookings')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.booking_id', $booking->booking_id)
            ->assertJsonPath('data.0.customer_name', 'Customer Test')
            ->assertJsonPath('data.0.service_name', 'Service Test')
            ->assertJsonPath('data.0.barber_name', 'Barber Test')
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.allowed_transitions', ['confirmed', 'cancelled']);

        // pending -> completed tidak diperbolehkan.
        $this->patchJson("/api/owner/bookings/{$booking->booking_id}/status", [
            'status' => 'completed',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);

        $this->patchJson("/api/owner/bookings/{$booking->booking_id}/status", [
            'status' => 'confirmed',
        ])->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->patchJson("/api/owner/bookings/{$booking->booking_id}/status", [
            'status' => 'completed',
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        // Status akhir tidak dapat diubah lagi.
        $this->patchJson("/api/owner/bookings/{$booking->booking_id}/status", [
            'status' => 'cancelled',
        ])->assertUnprocessable();

        $this->patchJson("/api/owner/bookings/{$booking->booking_id}/status", [
            'status' => 'bogus',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);

        $this->assertDatabaseHas('bookings', [
            'booking_id' => $booking->booking_id,
            'status' => 'completed',
        ]);
    }

    public function test_owner_booking_endpoints_require_authentication(): void
    {
        $this->getJson('/api/owner/bookings')->assertUnauthorized();
        $this->patchJson('/api/owner/bookings/1/status', ['status' => 'confirmed'])
            ->assertUnauthorized();
    }

    public function test_admin_account_is_rejected_from_owner_management_api(): void
    {
        $catalog = $this->createCatalog();
        $adminUser = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
        Admin::create(['user_id' => $adminUser->user_id, 'role' => 'admin']);

        Sanctum::actingAs($adminUser);
        $shopId = $catalog['shop']->go_barbershop_id;

        $this->getJson("/api/owner/barbershops/{$shopId}/services")
            ->assertForbidden();
        $this->getJson('/api/owner/bookings')->assertForbidden();
    }

    /**
     * @return array{user: User, owner: Owner, shop: GoBarberShop, service: Service, barber: Barber}
     */
    private function createCatalog(string $suffix = 'Test'): array
    {
        $user = User::factory()->create([
            'role' => 'owner',
            'status' => 'active',
        ]);
        $admin = Admin::query()->create([
            'user_id' => $user->user_id,
            'role' => 'owner',
        ]);
        $owner = Owner::query()->create([
            'admin_id' => $admin->admin_id,
            'nama_owners' => 'Owner '.$suffix,
            'email' => $user->email,
            'phone' => '081234567890',
        ]);
        $shop = GoBarberShop::query()->create([
            'owner_id' => $owner->owner_id,
            'barbershop_name' => 'Barbershop '.$suffix,
            'open_time' => '09:00:00',
            'close_time' => '18:00:00',
        ]);

        $tenantContext = app(TenantContext::class);
        $tenantContext->set($shop);

        try {
            $service = Service::query()->create([
                'service_name' => 'Service '.$suffix,
                'price' => 25000,
                'duration' => 30,
                'is_available' => true,
            ]);
            $barber = Barber::query()->create([
                'barber_name' => 'Barber '.$suffix,
                'specialty' => 'Haircut',
            ]);
        } finally {
            $tenantContext->clear();
        }

        return [
            'user' => $user,
            'owner' => $owner,
            'shop' => $shop,
            'service' => $service,
            'barber' => $barber,
        ];
    }

    /**
     * @param  array{shop: GoBarberShop, service: Service, barber: Barber}  $catalog
     */
    private function createBookingRecord(array $catalog, string $status): Booking
    {
        $tenantContext = app(TenantContext::class);
        $tenantContext->set($catalog['shop']);

        try {
            $customer = Customer::query()->create([
                'name' => 'Customer Test',
                'phone' => '6281234567890',
            ]);

            return $customer->bookings()->create([
                'service_id' => $catalog['service']->service_id,
                'barber_id' => $catalog['barber']->barber_id,
                'booking_date' => now()->addDay()->toDateString(),
                'time_slot' => '09:00:00',
                'end_time' => '09:30:00',
                'status' => $status,
            ]);
        } finally {
            $tenantContext->clear();
        }
    }
}
