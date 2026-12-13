<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Admin;
use App\Models\Barber;
use App\Models\BarberSchedule;
use App\Models\GoBarberShop;
use App\Models\Owner;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarberScheduleControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_list_only_schedules_for_their_barber(): void
    {
        ['owner' => $owner, 'barber' => $barber] = $this->createOwnerAndBarber();
        ['barber' => $otherBarber] = $this->createOwnerAndBarber();

        $this->createSchedule($barber, 'Senin', '09:00:00', '12:00:00');
        $this->createSchedule($otherBarber, 'Selasa', '13:00:00', '17:00:00');

        $response = $this->actingAs($owner->admin->user)->get(
            route('owner.barber.schedules.index', ['barber' => $barber->barber_id])
        );

        $response->assertOk()
            ->assertSee($barber->barber_name)
            ->assertSee('Senin')
            ->assertSee('09:00')
            ->assertDontSee($otherBarber->barber_name)
            ->assertDontSee('Selasa');
    }

    public function test_owner_cannot_open_another_owners_barber_schedule(): void
    {
        ['owner' => $owner] = $this->createOwnerAndBarber();
        ['barber' => $otherBarber] = $this->createOwnerAndBarber();

        $response = $this->actingAs($owner->admin->user)->get(
            route('owner.barber.schedules.index', [
                'barber' => $otherBarber->barber_id,
            ])
        );

        $response->assertNotFound();
    }

    public function test_owner_can_open_create_and_edit_forms_for_their_barber(): void
    {
        ['owner' => $owner, 'barber' => $barber] = $this->createOwnerAndBarber();
        $schedule = $this->createSchedule(
            $barber,
            'Senin',
            '09:00:00',
            '12:00:00'
        );
        $this->actingAs($owner->admin->user);

        $this->get(route('owner.barber.schedules.create', [
            'barber' => $barber->barber_id,
        ]))->assertOk()
            ->assertSee($barber->barber_name)
            ->assertSee('Minggu');

        $this->get(route('owner.barber.schedules.edit', [
            'barber' => $barber->barber_id,
            'schedule' => $schedule->barber_schedule_id,
        ]))->assertOk()
            ->assertSee($barber->barber_name)
            ->assertSee('Senin');
    }

    public function test_owner_can_create_update_and_delete_non_overlapping_shifts(): void
    {
        ['owner' => $owner, 'barber' => $barber] = $this->createOwnerAndBarber();

        $createResponse = $this->actingAs($owner->admin->user)->post(
            route('owner.barber.schedules.store', ['barber' => $barber->barber_id]),
            [
                'day' => 'Senin',
                'start_time' => '09:00',
                'end_time' => '12:00',
                'status' => '1',
            ]
        );

        $createResponse->assertRedirectToRoute(
            'owner.barber.schedules.index',
            ['barber' => $barber->barber_id]
        );
        $this->assertDatabaseHas('barber_schedules', [
            'barber_id' => $barber->barber_id,
            'day' => 'Senin',
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'status' => true,
        ]);

        $this->post(
            route('owner.barber.schedules.store', ['barber' => $barber->barber_id]),
            [
                'day' => 'Senin',
                'start_time' => '12:00',
                'end_time' => '14:00',
                'status' => '1',
            ]
        )->assertRedirectToRoute(
            'owner.barber.schedules.index',
            ['barber' => $barber->barber_id]
        );

        $schedules = $barber->schedules()->orderBy('start_time')->get();
        $firstSchedule = $schedules->first();
        $secondSchedule = $schedules->last();

        $this->put(
            route('owner.barber.schedules.update', [
                'barber' => $barber->barber_id,
                'schedule' => $firstSchedule->barber_schedule_id,
            ]),
            [
                'day' => 'Selasa',
                'start_time' => '10:00',
                'end_time' => '11:00',
                'status' => '0',
            ]
        )->assertRedirectToRoute(
            'owner.barber.schedules.index',
            ['barber' => $barber->barber_id]
        );

        $this->assertDatabaseHas('barber_schedules', [
            'barber_schedule_id' => $firstSchedule->barber_schedule_id,
            'day' => 'Selasa',
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'status' => false,
        ]);

        $this->delete(
            route('owner.barber.schedules.destroy', [
                'barber' => $barber->barber_id,
                'schedule' => $secondSchedule->barber_schedule_id,
            ])
        )->assertRedirectToRoute(
            'owner.barber.schedules.index',
            ['barber' => $barber->barber_id]
        );

        $this->assertDatabaseMissing('barber_schedules', [
            'barber_schedule_id' => $secondSchedule->barber_schedule_id,
        ]);
    }

    public function test_owner_cannot_edit_or_delete_a_schedule_for_another_barber(): void
    {
        ['owner' => $owner, 'barber' => $barber] = $this->createOwnerAndBarber();
        ['barber' => $otherBarber] = $this->createOwnerAndBarber();
        $otherSchedule = $this->createSchedule(
            $otherBarber,
            'Senin',
            '09:00:00',
            '12:00:00'
        );

        $this->actingAs($owner->admin->user)->get(
            route('owner.barber.schedules.edit', [
                'barber' => $barber->barber_id,
                'schedule' => $otherSchedule->barber_schedule_id,
            ])
        )->assertNotFound();

        $this->delete(
            route('owner.barber.schedules.destroy', [
                'barber' => $barber->barber_id,
                'schedule' => $otherSchedule->barber_schedule_id,
            ])
        )->assertNotFound();

        $this->assertDatabaseHas('barber_schedules', [
            'barber_schedule_id' => $otherSchedule->barber_schedule_id,
        ]);
    }

    public function test_owner_cannot_save_invalid_or_overlapping_shift_times(): void
    {
        ['owner' => $owner, 'barber' => $barber] = $this->createOwnerAndBarber();
        $existingSchedule = $this->createSchedule(
            $barber,
            'Senin',
            '09:00:00',
            '12:00:00'
        );
        $this->actingAs($owner->admin->user);

        $this->post(
            route('owner.barber.schedules.store', ['barber' => $barber->barber_id]),
            [
                'day' => 'Selasa',
                'start_time' => '11:00',
                'end_time' => '11:00',
                'status' => '1',
            ]
        )->assertInvalid([
            'end_time' => 'Jam selesai harus lebih besar daripada jam mulai.',
        ]);

        $this->post(
            route('owner.barber.schedules.store', ['barber' => $barber->barber_id]),
            [
                'day' => 'Senin',
                'start_time' => '11:00',
                'end_time' => '13:00',
                'status' => '1',
            ]
        )->assertInvalid([
            'start_time' => 'Rentang waktu bertabrakan dengan jadwal barber yang sudah ada.',
        ]);

        $this->assertDatabaseCount('barber_schedules', 1);
        $this->assertModelExists($existingSchedule);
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
            'open_time' => '08:00:00',
            'close_time' => '21:00:00',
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

    private function createSchedule(
        Barber $barber,
        string $day,
        string $startTime,
        string $endTime
    ): BarberSchedule {
        return $barber->schedules()->create([
            'day' => $day,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'status' => true,
        ]);
    }
}
