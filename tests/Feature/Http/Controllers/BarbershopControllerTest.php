<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Admin;
use App\Models\Location;
use App\Models\Owner;
use App\Models\OwnerSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarbershopControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_a_barbershop_from_the_barbershop_form(): void
    {
        $owner = $this->createOwner();
        $otherOwner = $this->createOwner();
        $locationText = 'Jl. Sudirman No. 10, Jakarta Selatan';

        $this->actingAs($owner->admin->user)
            ->get(route('owner.barbershop.create'))
            ->assertOk()
            ->assertSee('name="location_text"', false)
            ->assertDontSee('name="location_id"', false);

        $response = $this->post(
            route('owner.barbershop.store'),
            [
                'barbershop_name' => 'Nopal Barber',
                'location_text' => $locationText,
                'description' => 'Potong rambut profesional',
                'open_time' => '09:00',
                'close_time' => '18:00',
                'owner_id' => $otherOwner->owner_id,
            ]
        );

        $response->assertRedirectToRoute('owner.barbershop')
            ->assertSessionHas('success', 'Barbershop berhasil ditambahkan.');

        $this->assertDatabaseHas('go_barbershops', [
            'owner_id' => $owner->owner_id,
            'barbershop_name' => 'Nopal Barber',
            'location_text' => $locationText,
            'description' => 'Potong rambut profesional',
            'open_time' => '09:00',
            'close_time' => '18:00',
        ]);
        $this->assertDatabaseMissing('go_barbershops', [
            'owner_id' => $otherOwner->owner_id,
            'barbershop_name' => 'Nopal Barber',
        ]);
    }

    public function test_owner_dashboard_displays_the_saved_barbershop_photo_url(): void
    {
        $owner = $this->createOwner();
        $location = Location::query()->create([
            'city' => 'Banyuwangi',
            'province' => 'Jawa Timur',
        ]);
        $barbershop = $owner->goBarberShops()->create([
            'barbershop_name' => 'Devi BER',
            'location_id' => $location->location_id,
            'description' => 'Barbershop test',
            'photo' => 'images/barbershops/devi-ber.jpg',
            'open_time' => '09:00',
            'close_time' => '18:00',
        ]);

        $this->actingAs($owner->admin->user)
            ->get(route('owner.barbershop.edit', $barbershop->go_barbershop_id))
            ->assertOk()
            ->assertSee(asset('images/barbershops/devi-ber.jpg'), false)
            ->assertSee('name="location_text"', false)
            ->assertSee('value="Banyuwangi, Jawa Timur"', false)
            ->assertDontSee('name="location_id"', false);
    }

    public function test_owner_can_update_the_barbershop_location(): void
    {
        $owner = $this->createOwner();
        $previousLocation = Location::query()->create([
            'city' => 'Banyuwangi',
            'province' => 'Jawa Timur',
        ]);
        $locationText = 'Jl. Darmo, Surabaya';
        $barbershop = $owner->goBarberShops()->create([
            'barbershop_name' => 'Devi BER',
            'location_id' => $previousLocation->location_id,
            'description' => 'Barbershop test',
            'open_time' => '09:00',
            'close_time' => '18:00',
        ]);

        $response = $this->actingAs($owner->admin->user)
            ->put(route('owner.barbershop.update', $barbershop->go_barbershop_id), [
                'barbershop_name' => 'Devi BER',
                'location_text' => $locationText,
                'description' => 'Barbershop test',
                'open_time' => '09:00',
                'close_time' => '18:00',
            ]);

        $response->assertRedirectToRoute('owner.barbershop')
            ->assertSessionHas('success', 'Barbershop berhasil diperbarui.');

        $this->assertDatabaseHas('go_barbershops', [
            'go_barbershop_id' => $barbershop->go_barbershop_id,
            'location_id' => $previousLocation->location_id,
            'location_text' => $locationText,
        ]);
    }

    private function createOwner(): Owner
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

        return $owner;
    }
}
