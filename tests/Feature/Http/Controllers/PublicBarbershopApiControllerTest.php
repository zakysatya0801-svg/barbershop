<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Admin;
use App\Models\GoBarberShop;
use App\Models\Location;
use App\Models\Owner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicBarbershopApiControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_receives_active_barbershops_from_all_owners_without_owner_details(): void
    {
        $firstOwner = $this->createOwner();
        $secondOwner = $this->createOwner();
        $firstBarbershop = $this->createBarbershop($firstOwner, 'Barbershop Pertama');
        $secondBarbershop = $this->createBarbershop($secondOwner, 'Barbershop Kedua');
        $deletedBarbershop = $this->createBarbershop($firstOwner, 'Barbershop Dihapus');
        $deletedBarbershop->delete();

        $response = $this->getJson('/api/barbershops');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Daftar barbershop berhasil diambil.')
            ->assertExactJson([
                'success' => true,
                'message' => 'Daftar barbershop berhasil diambil.',
                'data' => [
                    [
                        'go_barbershop_id' => $firstBarbershop->go_barbershop_id,
                        'barbershop_name' => 'Barbershop Pertama',
                        'description' => 'Deskripsi publik',
                        'photo' => null,
                        'open_time' => '09:00:00',
                        'close_time' => '18:00:00',
                        'location' => [
                            'city' => 'Bandung',
                            'province' => 'Jawa Barat',
                        ],
                    ],
                    [
                        'go_barbershop_id' => $secondBarbershop->go_barbershop_id,
                        'barbershop_name' => 'Barbershop Kedua',
                        'description' => 'Deskripsi publik',
                        'photo' => null,
                        'open_time' => '09:00:00',
                        'close_time' => '18:00:00',
                        'location' => [
                            'city' => 'Bandung',
                            'province' => 'Jawa Barat',
                        ],
                    ],
                ],
            ]);
    }

    private function createOwner(): Owner
    {
        $user = User::factory()->create();
        $admin = Admin::query()->create([
            'user_id' => $user->user_id,
            'role' => 'owner',
        ]);

        return Owner::query()->create([
            'admin_id' => $admin->admin_id,
            'nama_owners' => 'Data pribadi Owner',
            'email' => $user->email,
            'phone' => '081234567890',
        ]);
    }

    private function createBarbershop(Owner $owner, string $name): GoBarberShop
    {
        $location = Location::query()->create([
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
        ]);

        return GoBarberShop::query()->create([
            'owner_id' => $owner->owner_id,
            'location_id' => $location->location_id,
            'barbershop_name' => $name,
            'description' => 'Deskripsi publik',
            'open_time' => '09:00:00',
            'close_time' => '18:00:00',
        ]);
    }
}
