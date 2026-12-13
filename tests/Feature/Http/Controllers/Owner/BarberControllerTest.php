<?php

namespace Tests\Feature\Http\Controllers\Owner;

use App\Models\Admin;
use App\Models\Barber;
use App\Models\GoBarberShop;
use App\Models\Owner;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarberControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_delete_their_barber_and_cascade_the_schedule(): void
    {
        ['owner' => $owner, 'barber' => $barber] = $this->createOwnerAndBarber();
        $schedule = $barber->schedules()->create([
            'day' => 'Senin',
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'status' => true,
        ]);

        $response = $this->actingAs($owner->admin->user)->delete(
            route('owner.barber.destroy', ['barber' => $barber->barber_id])
        );

        $response->assertRedirectToRoute('owner.barber')
            ->assertSessionHas('success', 'Data barber berhasil dihapus.');
        $this->assertDatabaseMissing('barbers', [
            'barber_id' => $barber->barber_id,
        ]);
        $this->assertDatabaseMissing('barber_schedules', [
            'barber_schedule_id' => $schedule->barber_schedule_id,
        ]);
    }

    public function test_owner_cannot_delete_another_owners_barber(): void
    {
        ['owner' => $owner] = $this->createOwnerAndBarber();
        ['barber' => $otherBarber] = $this->createOwnerAndBarber();

        $response = $this->actingAs($owner->admin->user)->delete(
            route('owner.barber.destroy', [
                'barber' => $otherBarber->barber_id,
            ])
        );

        $response->assertNotFound();
        $this->assertDatabaseHas('barbers', [
            'barber_id' => $otherBarber->barber_id,
            'go_barbershop_id' => $otherBarber->go_barbershop_id,
        ]);
    }

    public function test_owner_gets_not_found_for_a_missing_barber_id(): void
    {
        ['owner' => $owner, 'barber' => $barber] = $this->createOwnerAndBarber();

        $response = $this->actingAs($owner->admin->user)->delete(
            route('owner.barber.destroy', ['barber' => 999999])
        );

        $response->assertNotFound();
        $this->assertDatabaseHas('barbers', [
            'barber_id' => $barber->barber_id,
        ]);
    }

    /**
     * @return array{owner: Owner, barber: Barber}
     */
    private function createOwnerAndBarber(): array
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
        $owner->subscriptions()->create([
            'plan' => 'monthly',
            'amount' => 0,
            'status' => 'active',
            'is_transition' => true,
            'starts_at' => now(),
            'ends_at' => now()->addDays(30),
        ]);
        $barbershop = GoBarberShop::query()->create([
            'owner_id' => $owner->owner_id,
            'barbershop_name' => 'Shop '.$user->user_id,
            'open_time' => '09:00:00',
            'close_time' => '18:00:00',
        ]);

        $tenantContext = app(TenantContext::class);
        $tenantContext->set($barbershop);

        try {
            $barber = Barber::query()->create([
                'barber_name' => 'Barber '.$user->user_id,
                'specialty' => 'Haircut',
            ]);
        } finally {
            $tenantContext->clear();
        }

        return [
            'owner' => $owner,
            'barber' => $barber,
        ];
    }
}
