<?php

namespace Tests\Feature\Database\Seeders;

use Database\Seeders\GoBarberE2EFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoBarberE2EFixtureSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixture_seed_is_idempotent_and_does_not_create_bookings(): void
    {
        config([
            'app.e2e_owner_password' => bin2hex(random_bytes(32)),
        ]);

        $this->seed(GoBarberE2EFixtureSeeder::class);
        $this->seed(GoBarberE2EFixtureSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('admins', 1);
        $this->assertDatabaseCount('owners', 1);
        $this->assertDatabaseCount('locations', 1);
        $this->assertDatabaseCount('go_barbershops', 1);
        $this->assertDatabaseCount('services', 1);
        $this->assertDatabaseCount('barbers', 1);
        $this->assertDatabaseCount('barber_schedules', 7);
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('bookings', 0);
    }
}
