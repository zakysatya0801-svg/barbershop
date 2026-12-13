<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\GoBarberShop;
use App\Models\Location;
use App\Models\Owner;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class GoBarberE2EFixtureSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing')) {
            throw new RuntimeException(
                'GoBarber E2E fixtures may only be seeded in the testing environment.'
            );
        }

        $ownerPassword = config('app.e2e_owner_password');

        if (! is_string($ownerPassword) || $ownerPassword === '') {
            throw new RuntimeException(
                'E2E_OWNER_PASSWORD must be configured for the testing environment.'
            );
        }

        DB::transaction(function () use ($ownerPassword): void {
            $ownerEmail = 'e2e.owner@gobarber.test';

            $user = User::query()->updateOrCreate(
                ['email' => $ownerEmail],
                [
                    'name' => 'GoBarber E2E Owner',
                    'password' => Hash::make($ownerPassword),
                    'role' => 'owner',
                    'status' => 'active',
                ]
            );

            $admin = Admin::query()->updateOrCreate(
                ['user_id' => $user->user_id],
                ['role' => 'owner']
            );

            $owner = Owner::query()->updateOrCreate(
                ['email' => $ownerEmail],
                [
                    'admin_id' => $admin->admin_id,
                    'nama_owners' => 'GoBarber E2E Owner',
                    'phone' => '6280000000001',
                ]
            );

            $location = Location::query()->updateOrCreate(
                [
                    'city' => 'Banyuwangi',
                    'province' => 'Jawa Timur',
                ],
                []
            );

            $barbershop = GoBarberShop::withTrashed()->updateOrCreate(
                [
                    'owner_id' => $owner->owner_id,
                    'barbershop_name' => 'GoBarber E2E Barbershop',
                ],
                [
                    'location_id' => $location->location_id,
                    'description' => 'Fixture khusus pengujian end-to-end.',
                    'photo' => null,
                    'open_time' => '09:00:00',
                    'close_time' => '17:00:00',
                ]
            );

            if ($barbershop->trashed()) {
                $barbershop->restore();
            }

            $tenantContext = app(TenantContext::class);
            $tenantContext->set($barbershop);

            try {
                $barbershop->services()->updateOrCreate(
                    ['service_name' => 'E2E Haircut'],
                    [
                        'price' => 25000,
                        'duration' => 30,
                        'description' => 'Layanan fixture E2E.',
                        'is_available' => true,
                    ]
                );

                $barber = $barbershop->barbers()->updateOrCreate(
                    ['barber_name' => 'E2E Barber'],
                    ['specialty' => 'Haircut']
                );

                foreach ([
                    'Senin',
                    'Selasa',
                    'Rabu',
                    'Kamis',
                    'Jumat',
                    'Sabtu',
                    'Minggu',
                ] as $day) {
                    $barber->schedules()->updateOrCreate(
                        [
                            'day' => $day,
                            'start_time' => '09:00:00',
                        ],
                        [
                            'end_time' => '17:00:00',
                            'status' => true,
                        ]
                    );
                }
            } finally {
                $tenantContext->clear();
            }
        });
    }
}
