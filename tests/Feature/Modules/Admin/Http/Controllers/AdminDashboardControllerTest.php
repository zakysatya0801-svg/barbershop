<?php

namespace Tests\Feature\Modules\Admin\Http\Controllers;

use App\Models\Barber;
use App\Models\BarbershopQrToken;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\GoBarberShop;
use App\Models\Service;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Modules\Admin\Concerns\CreatesCommissionData;
use Tests\TestCase;

class AdminDashboardControllerTest extends TestCase
{
    use CreatesCommissionData;
    use RefreshDatabase;

    public function test_admin_can_create_a_barbershop_qr_without_showing_qr_cards_on_dashboard(): void
    {
        Storage::fake('public');

        $admin = $this->createUserWithRole('admin');
        $barbershop = $this->createBarbershopFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.barbershops.qr-code.store', $barbershop))
            ->assertRedirectToRoute('admin.dashboard')
            ->assertSessionHas('status');

        $qrToken = BarbershopQrToken::query()->sole();

        $this->assertTrue(Storage::disk('public')->exists($qrToken->qrImagePath()));

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee($barbershop->barbershop_name)
            ->assertDontSee($qrToken->qrImagePath())
            ->assertDontSee('Unduh SVG')
            ->assertDontSee('Kelola QR Code barbershop')
            ->assertSee(
                'href="'.route('admin.barbers.index', [
                    'barbershop_id' => $barbershop->go_barbershop_id,
                ]).'"',
                false
            )
            ->assertSee(
                'href="'.route('admin.services.index', [
                    'barbershop_id' => $barbershop->go_barbershop_id,
                ]).'"',
                false
            )
            ->assertSee(
                'href="'.route('admin.bookings.index', [
                    'barbershop_id' => $barbershop->go_barbershop_id,
                ]).'"',
                false
            );
    }

    public function test_admin_dashboard_shows_store_scoped_statistics_and_chart_data(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00:00', 'Asia/Jakarta'));

        $admin = $this->createUserWithRole('admin');
        $barbershop = $this->createBarbershopFor($admin);
        $otherShop = $this->createBarbershopFor(
            $this->createUserWithRole('admin')
        );

        [, , $popularBooking] = $this->createBookingData(
            $barbershop,
            'Popular Cut',
            'Barber One',
            [
                ['pending', '2026-12-14'],
                ['confirmed', '2026-12-14'],
                ['completed', '2026-12-13'],
                ['cancelled', '2026-12-13'],
            ]
        );
        $this->createBookingData(
            $barbershop,
            'Second Cut',
            'Barber Two',
            [['completed', '2026-12-13']]
        );
        [, , $foreignBooking] = $this->createBookingData(
            $otherShop,
            'Other Shop Cut',
            'Other Barber',
            [['pending', '2026-12-14'], ['pending', '2026-12-14']]
        );

        $this->createPayment($popularBooking, 123456, 'paid');
        $this->createPayment($popularBooking, 500000, 'pending');
        $this->createPayment($foreignBooking, 999999, 'paid');

        $response = $this->actingAs($admin)->get(route('admin.dashboard', [
            'barbershop_id' => $barbershop->go_barbershop_id,
            'period' => 'daily',
        ]));

        $response->assertOk()
            ->assertSee($barbershop->barbershop_name)
            ->assertSee('Popular Cut')
            ->assertSee('Second Cut')
            ->assertSee('Barber One')
            ->assertSee('Barber Two')
            ->assertSee('Rp123.456')
            ->assertSee('data-stat="bookings">5', false)
            ->assertSee('data-stat="today">2', false)
            ->assertSee('data-stat="pending">1', false)
            ->assertSee('data-stat="confirmed">1', false)
            ->assertSee('data-stat="completed">2', false)
            ->assertSee('data-stat="cancelled">1', false)
            ->assertSee('data-stat="services">2', false)
            ->assertSee('data-stat="barbers">2', false)
            ->assertDontSee('Other Shop Cut')
            ->assertDontSee('Other Barber')
            ->assertDontSee('Rp999.999')
            ->assertSee('booking-chart', false)
            ->assertSee('revenue-chart', false)
            ->assertSee('service-chart', false)
            ->assertSee('barber-chart', false)
            ->assertSee('&quot;bookings&quot;:[0,0,0,0,0,3,2]', false)
            ->assertSee('&quot;revenue&quot;:[0,0,0,0,0,0,123456]', false)
            ->assertSee(
                '&quot;serviceLabels&quot;:[&quot;Popular Cut&quot;,&quot;Second Cut&quot;]',
                false
            )
            ->assertSee(
                '&quot;barberLabels&quot;:[&quot;Barber One&quot;,&quot;Barber Two&quot;]',
                false
            );
    }

    public function test_admin_dashboard_supports_weekly_and_monthly_chart_periods(): void
    {
        $admin = $this->createUserWithRole('admin');
        $barbershop = $this->createBarbershopFor($admin);

        $this->actingAs($admin)
            ->get(route('admin.dashboard', [
                'barbershop_id' => $barbershop->go_barbershop_id,
                'period' => 'weekly',
            ]))
            ->assertOk()
            ->assertSee('data-chart-period="weekly"', false)
            ->assertSee('data-chart-points="8"', false)
            ->assertSee('value="weekly" selected', false);

        $this->get(route('admin.dashboard', [
            'barbershop_id' => $barbershop->go_barbershop_id,
            'period' => 'monthly',
        ]))
            ->assertOk()
            ->assertSee('data-chart-period="monthly"', false)
            ->assertSee('data-chart-points="12"', false)
            ->assertSee('value="monthly" selected', false);
    }

    public function test_service_popularity_includes_booked_services_that_are_unavailable(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00:00', 'Asia/Jakarta'));

        $admin = $this->createUserWithRole('admin');
        $barbershop = $this->createBarbershopFor($admin);

        $this->createBookingData(
            $barbershop,
            'Available Cut',
            'Available Barber',
            [['pending', '2026-12-14']]
        );
        $this->createBookingData(
            $barbershop,
            'Formerly Available Cut',
            'Former Barber',
            [
                ['completed', '2026-12-13'],
                ['completed', '2026-12-14'],
            ],
            isAvailable: false
        );

        $this->actingAs($admin)
            ->get(route('admin.dashboard', [
                'barbershop_id' => $barbershop->go_barbershop_id,
            ]))
            ->assertOk()
            ->assertSee('data-stat="services">1', false)
            ->assertSee('Available Cut')
            ->assertSee(
                '&quot;serviceLabels&quot;:[&quot;Formerly Available Cut&quot;,&quot;Available Cut&quot;]',
                false
            );
    }

    public function test_admin_dashboard_renders_empty_state_when_no_store_exists(): void
    {
        $admin = $this->createUserWithRole('admin');

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Belum ada toko yang terdaftar untuk ditampilkan.')
            ->assertDontSee('Kelola QR Code barbershop');
    }

    /**
     * @param  list<array{0: string, 1: string}>  $bookingData
     * @return array{Service, Barber, Booking}
     */
    private function createBookingData(
        GoBarberShop $barbershop,
        string $serviceName,
        string $barberName,
        array $bookingData,
        bool $isAvailable = true
    ): array {
        $tenantContext = app(TenantContext::class);
        $tenantContext->set($barbershop);

        try {
            $service = Service::query()->create([
                'service_name' => $serviceName,
                'price' => 50000,
                'duration' => 30,
                'is_available' => $isAvailable,
            ]);
            $barber = Barber::query()->create([
                'barber_name' => $barberName,
                'specialty' => 'Classic Cut',
            ]);
            $firstBooking = null;

            foreach ($bookingData as [$status, $date]) {
                $customer = Customer::query()->create([
                    'name' => 'Customer '.$serviceName.' '.$date.' '.$status,
                    'phone' => '081234567890',
                ]);
                $booking = Booking::query()->create([
                    'customer_id' => $customer->customer_id,
                    'service_id' => $service->service_id,
                    'barber_id' => $barber->barber_id,
                    'booking_date' => $date,
                    'time_slot' => '10:00',
                    'status' => $status,
                ]);
                $firstBooking ??= $booking;
            }

            return [$service, $barber, $firstBooking];
        } finally {
            $tenantContext->clear();
        }
    }

    private function createPayment(Booking $booking, int $amount, string $status): void
    {
        $columns = Schema::getColumnListing('payments');
        $attributes = [
            'booking_id' => $booking->booking_id,
            in_array('amount', $columns, true) ? 'amount' : 'ammound' => $amount,
            in_array('payment_status', $columns, true) ? 'payment_status' : 'paymand_status' => $status,
            in_array('payment_method', $columns, true) ? 'payment_method' : 'paymand_method' => 'cash',
            'created_at' => now('Asia/Jakarta'),
            'updated_at' => now('Asia/Jakarta'),
        ];

        DB::table('payments')->insert($attributes);
    }
}
