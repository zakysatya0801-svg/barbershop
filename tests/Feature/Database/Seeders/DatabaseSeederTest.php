<?php

namespace Tests\Feature\Database\Seeders;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_does_not_create_sample_barbershops(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('go_barbershops', 0);
    }
}
