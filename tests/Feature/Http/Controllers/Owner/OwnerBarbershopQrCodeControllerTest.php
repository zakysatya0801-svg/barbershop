<?php

namespace Tests\Feature\Http\Controllers\Owner;

use App\Models\Admin;
use App\Models\BarbershopQrToken;
use App\Models\GoBarberShop;
use App\Models\Owner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OwnerBarbershopQrCodeControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_dashboard_displays_active_qr_codes_for_owned_stores(): void
    {
        Storage::fake('public');

        [$user, $owner] = $this->createOwner();
        $firstShop = $this->createBarbershop($owner, 'Shop Pertama');
        $secondShop = $this->createBarbershop($owner, 'Shop Kedua');
        [, $otherOwner] = $this->createOwner();
        $otherShop = $this->createBarbershop($otherOwner, 'Toko Owner Lain');
        $firstToken = $this->createActiveQr($firstShop);
        $secondToken = $this->createActiveQr($secondShop);
        Storage::disk('public')->put($firstToken->qrImagePath(), '<svg></svg>');
        Storage::disk('public')->put($secondToken->qrImagePath(), '<svg></svg>');

        $this->actingAs($user)
            ->get(route('client.dashboard'))
            ->assertOk()
            ->assertSee('Shop Pertama')
            ->assertSee('Shop Kedua')
            ->assertDontSee($otherShop->barbershop_name)
            ->assertSee($firstToken->qrImagePath(), false)
            ->assertSee($secondToken->qrImagePath(), false)
            ->assertSee('alt="QR Code Shop Pertama"', false)
            ->assertSee('alt="QR Code Shop Kedua"', false)
            ->assertSee('Pindai untuk membuka halaman toko.')
            ->assertDontSee('Buka halaman toko');
    }

    public function test_owner_can_generate_a_qr_for_their_store_and_see_it_on_dashboard(): void
    {
        Storage::fake('public');

        [$user, $owner] = $this->createOwner();
        $barbershop = $this->createBarbershop($owner, 'QR Shop');

        $this->actingAs($user)
            ->get(route('client.dashboard'))
            ->assertOk()
            ->assertSee('QR belum tersedia.')
            ->assertSee('Buat QR');

        $response = $this->actingAs($user)->post(
            route('owner.barbershop.qr-code.store', $barbershop)
        );

        $response->assertRedirectToRoute('client.dashboard')
            ->assertSessionHas('status', 'QR Code untuk QR Shop berhasil dibuat.');

        $qrToken = BarbershopQrToken::query()->sole();
        $this->assertSame('active', $qrToken->status);
        $this->assertTrue(Storage::disk('public')->exists($qrToken->qrImagePath()));

        $this->get(route('client.dashboard'))
            ->assertOk()
            ->assertSee('alt="QR Code QR Shop"', false)
            ->assertSee($qrToken->qrImagePath(), false)
            ->assertSee('Pindai untuk membuka halaman toko.')
            ->assertDontSee('Buka halaman toko');
    }

    public function test_guest_cannot_generate_an_owner_store_qr(): void
    {
        [, $owner] = $this->createOwner();
        $barbershop = $this->createBarbershop($owner, 'QR Shop');

        $this->post(route('owner.barbershop.qr-code.store', $barbershop))
            ->assertRedirectToRoute('login');

        $this->assertDatabaseCount('barbershop_qr_tokens', 0);
    }

    public function test_owner_cannot_generate_a_qr_for_another_owners_store(): void
    {
        Storage::fake('public');

        [$user] = $this->createOwner();
        [, $otherOwner] = $this->createOwner();
        $otherShop = $this->createBarbershop($otherOwner, 'Toko Owner Lain');

        $this->actingAs($user)
            ->post(route('owner.barbershop.qr-code.store', $otherShop))
            ->assertNotFound();

        $this->assertDatabaseCount('barbershop_qr_tokens', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    /**
     * @return array{User, Owner}
     */
    private function createOwner(): array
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
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
        ]);

        return [$user, $owner];
    }

    private function createBarbershop(Owner $owner, string $name): GoBarberShop
    {
        return $owner->goBarberShops()->create([
            'barbershop_name' => $name,
            'open_time' => '09:00:00',
            'close_time' => '18:00:00',
        ]);
    }

    private function createActiveQr(GoBarberShop $barbershop): BarbershopQrToken
    {
        return $barbershop->qrTokens()->create([
            'token_hash' => hash(
                'sha256',
                'active-token-'.$barbershop->go_barbershop_id
            ),
            'status' => 'active',
            'issued_at' => now(),
            'expires_at' => null,
            'revoked_at' => null,
        ]);
    }
}
