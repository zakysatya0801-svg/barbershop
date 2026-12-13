<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Barber;
use App\Models\GoBarberShop;
use App\Models\Owner;
use App\Models\Service;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicBarbershopCatalogApiControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_reads_only_available_services_and_barbers_for_the_selected_barbershop(): void
    {
        $selectedShop = $this->createBarbershop();
        $otherShop = $this->createBarbershop();
        $this->createCatalogFor($selectedShop, 'Selected');
        $this->createCatalogFor($selectedShop, 'Unavailable', false);
        $this->createCatalogFor($otherShop, 'Other');

        $this->getJson("/api/barbershops/{$selectedShop->go_barbershop_id}/services")
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Daftar layanan berhasil diambil.',
                'data' => [
                    [
                        'service_id' => 1,
                        'service_name' => 'Service Selected',
                        'photo' => null,
                        'price' => '25000.00',
                        'duration' => 30,
                        'is_available' => true,
                    ],
                ],
            ]);

        $this->getJson("/api/barbershops/{$selectedShop->go_barbershop_id}/barbers")
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Daftar barber berhasil diambil.',
                'data' => [
                    [
                        'barber_id' => 1,
                        'barber_name' => 'Barber Selected',
                        'specialty' => 'Haircut',
                        'photo' => null,
                    ],
                    [
                        'barber_id' => 2,
                        'barber_name' => 'Barber Unavailable',
                        'specialty' => 'Haircut',
                        'photo' => null,
                    ],
                ],
            ]);
    }

    public function test_missing_and_soft_deleted_barbershops_cannot_be_read(): void
    {
        $deletedShop = $this->createBarbershop();
        $deletedShop->delete();

        $this->getJson('/api/barbershops/999999/services')
            ->assertNotFound();

        $this->getJson(
            "/api/barbershops/{$deletedShop->go_barbershop_id}/barbers"
        )->assertNotFound();
    }

    public function test_guest_receives_empty_catalog_lists_when_shop_has_no_entries(): void
    {
        $barbershop = $this->createBarbershop();

        $this->getJson("/api/barbershops/{$barbershop->go_barbershop_id}/services")
            ->assertOk()
            ->assertJsonPath('data', []);

        $this->getJson("/api/barbershops/{$barbershop->go_barbershop_id}/barbers")
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_schedule_returns_only_stored_active_intervals_for_the_requested_day(): void
    {
        $barbershop = $this->createBarbershop();
        $otherBarbershop = $this->createBarbershop();
        $barber = $this->createBarberFor($barbershop, 'Selected');
        $otherBarber = $this->createBarberFor($otherBarbershop, 'Other');

        DB::table('barber_schedules')->insert([
            [
                'barber_id' => $barber->barber_id,
                'day' => 'Senin',
                'start_time' => '09:00:00',
                'end_time' => '12:00:00',
                'status' => true,
            ],
            [
                'barber_id' => $barber->barber_id,
                'day' => 'Senin',
                'start_time' => '13:00:00',
                'end_time' => '18:00:00',
                'status' => false,
            ],
        ]);

        $this->getJson(
            "/api/barbershops/{$barbershop->go_barbershop_id}/barbers/{$barber->barber_id}/schedule?date=2026-12-07"
        )
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Jadwal barber berhasil diambil.',
                'data' => [
                    'date' => '2026-12-07',
                    'day' => 'Senin',
                    'intervals' => [
                        [
                            'start_time' => '09:00:00',
                            'end_time' => '12:00:00',
                        ],
                    ],
                ],
            ]);

        $this->getJson(
            "/api/barbershops/{$barbershop->go_barbershop_id}/barbers/{$otherBarber->barber_id}/schedule?date=2026-12-07"
        )->assertNotFound();

        $this->getJson(
            "/api/barbershops/{$barbershop->go_barbershop_id}/barbers/{$barber->barber_id}/schedule?date=2026-12-08"
        )->assertJsonPath('data.intervals', []);
    }

    public function test_schedule_requires_a_date_in_the_expected_format(): void
    {
        $barbershop = $this->createBarbershop();
        $barber = $this->createBarberFor($barbershop, 'Selected');

        $this->getJson(
            "/api/barbershops/{$barbershop->go_barbershop_id}/barbers/{$barber->barber_id}/schedule?date=07-12-2026"
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date']);
    }

    private function createBarbershop(): GoBarberShop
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

        return GoBarberShop::query()->create([
            'owner_id' => $owner->owner_id,
            'barbershop_name' => 'Barbershop '.$user->user_id,
            'open_time' => '09:00:00',
            'close_time' => '18:00:00',
        ]);
    }

    private function createCatalogFor(
        GoBarberShop $barbershop,
        string $suffix,
        bool $isAvailable = true
    ): void {
        $tenantContext = app(TenantContext::class);
        $tenantContext->set($barbershop);

        try {
            Service::query()->create([
                'service_name' => 'Service '.$suffix,
                'price' => 25000,
                'duration' => 30,
                'is_available' => $isAvailable,
            ]);

            Barber::query()->create([
                'barber_name' => 'Barber '.$suffix,
                'specialty' => 'Haircut',
            ]);
        } finally {
            $tenantContext->clear();
        }
    }

    private function createBarberFor(
        GoBarberShop $barbershop,
        string $suffix
    ): Barber {
        $tenantContext = app(TenantContext::class);
        $tenantContext->set($barbershop);

        try {
            return Barber::query()->create([
                'barber_name' => 'Barber '.$suffix,
                'specialty' => 'Haircut',
            ]);
        } finally {
            $tenantContext->clear();
        }
    }
}
