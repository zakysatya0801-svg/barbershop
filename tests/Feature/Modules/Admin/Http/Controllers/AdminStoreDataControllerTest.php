<?php

namespace Tests\Feature\Modules\Admin\Http\Controllers;

use App\Models\Barber;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\GoBarberShop;
use App\Models\Service;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Modules\Admin\Concerns\CreatesCommissionData;
use Tests\TestCase;

class AdminStoreDataControllerTest extends TestCase
{
    use CreatesCommissionData;
    use RefreshDatabase;

    public function test_admin_lists_only_data_from_the_selected_store(): void
    {
        $admin = $this->createUserWithRole('admin');
        $barbershop = $this->createBarbershopFor($admin);
        $otherBarbershop = $this->createBarbershopFor(
            $this->createUserWithRole('admin')
        );
        $this->createStoreData($barbershop, 'Store Alpha');
        $this->createStoreData($otherBarbershop, 'Store Beta');

        $this->actingAs($admin)
            ->get(route('admin.barbers.index', [
                'barbershop_id' => $barbershop->go_barbershop_id,
            ]))
            ->assertOk()
            ->assertSee('Barber Store Alpha')
            ->assertDontSee('Barber Store Beta');

        $this->get(route('admin.services.index', [
            'barbershop_id' => $barbershop->go_barbershop_id,
        ]))
            ->assertOk()
            ->assertSee('Service Store Alpha')
            ->assertSee('Rp50.000')
            ->assertSee('30 menit')
            ->assertDontSee('Service Store Beta');

        $this->get(route('admin.bookings.index', [
            'barbershop_id' => $barbershop->go_barbershop_id,
        ]))
            ->assertOk()
            ->assertSee('BOOKING-STORE-ALPHA')
            ->assertSee('Barber Store Alpha')
            ->assertDontSee('BOOKING-STORE-BETA')
            ->assertDontSee('Customer Store Beta');
    }

    public function test_admin_can_open_the_barbershop_directory_and_choose_a_dashboard(): void
    {
        $admin = $this->createUserWithRole('admin');
        $barbershop = $this->createBarbershopFor($admin);

        $this->actingAs($admin)
            ->get(route('admin.barbershops.index'))
            ->assertOk()
            ->assertSee($barbershop->barbershop_name)
            ->assertSee(
                'href="'.route('admin.dashboard', [
                    'barbershop_id' => $barbershop->go_barbershop_id,
                ]).'"',
                false
            );
    }

    public function test_admin_data_pages_show_empty_states_when_no_store_exists(): void
    {
        $admin = $this->createUserWithRole('admin');

        $this->actingAs($admin)
            ->get(route('admin.barbers.index'))
            ->assertOk()
            ->assertSee('Belum ada toko yang terdaftar untuk ditampilkan.')
            ->assertDontSee('Pilih toko untuk melihat data.');

        $this->get(route('admin.bookings.index'))
            ->assertOk()
            ->assertSee('Belum ada toko yang terdaftar untuk ditampilkan.')
            ->assertDontSee('Pilih toko untuk melihat data.');
    }

    public function test_admin_data_pages_show_empty_states_for_a_store_without_records(): void
    {
        $admin = $this->createUserWithRole('admin');
        $barbershop = $this->createBarbershopFor($admin);

        $this->actingAs($admin)
            ->get(route('admin.barbers.index', [
                'barbershop_id' => $barbershop->go_barbershop_id,
            ]))
            ->assertOk()
            ->assertSee('Belum ada barber di toko ini.');

        $this->get(route('admin.services.index', [
            'barbershop_id' => $barbershop->go_barbershop_id,
        ]))
            ->assertOk()
            ->assertSee('Belum ada layanan tersedia di toko ini.');

        $this->get(route('admin.bookings.index', [
            'barbershop_id' => $barbershop->go_barbershop_id,
        ]))
            ->assertOk()
            ->assertSee('Belum ada booking di toko ini.');
    }

    /**
     * @return array{Service, Barber, Booking}
     */
    private function createStoreData(GoBarberShop $barbershop, string $suffix): array
    {
        $tenantContext = app(TenantContext::class);
        $tenantContext->set($barbershop);

        try {
            $service = Service::query()->create([
                'service_name' => 'Service '.$suffix,
                'price' => 50000,
                'duration' => 30,
                'is_available' => true,
            ]);
            $barber = Barber::query()->create([
                'barber_name' => 'Barber '.$suffix,
                'specialty' => 'Classic Cut',
            ]);
            $customer = Customer::query()->create([
                'name' => 'Customer '.$suffix,
                'phone' => '08123456789'.($suffix === 'Store Alpha' ? '1' : '2'),
            ]);
            $booking = Booking::query()->create([
                'customer_id' => $customer->customer_id,
                'service_id' => $service->service_id,
                'barber_id' => $barber->barber_id,
                'booking_date' => '2026-12-14',
                'time_slot' => '10:00',
                'status' => 'confirmed',
                'booking_code' => 'BOOKING-'.str_replace(' ', '-', strtoupper($suffix)),
            ]);

            return [$service, $barber, $booking];
        } finally {
            $tenantContext->clear();
        }
    }
}
