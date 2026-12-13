<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Admin;
use App\Models\Owner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AuthApiControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_register_through_the_existing_laravel_api(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'email' => 'new-owner@example.test',
            'password' => 'secure-password',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'owner')
            ->assertJsonStructure([
                'data' => [
                    'owner' => ['owner_id'],
                ],
            ])
            ->assertJsonPath('data.token_type', 'Bearer');

        $user = User::where('email', 'new-owner@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole('owner'));
        $this->assertNotEmpty($response->json('data.token'));
        $this->assertDatabaseHas('owners', [
            'admin_id' => $user->admin->admin_id,
            'email' => 'new-owner@example.test',
        ]);
    }

    public function test_owner_registration_rejects_a_duplicate_email(): void
    {
        $this->createOwner('duplicate@example.test');

        $this->postJson('/api/auth/register', [
            'email' => 'duplicate@example.test',
            'password' => 'secure-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_owner_can_login_and_read_their_profile_with_sanctum(): void
    {
        $user = $this->createOwner('owner-login@example.test');

        $login = $this->postJson('/api/auth/login', [
            'email' => 'owner-login@example.test',
            'password' => 'secure-password',
        ]);

        $login->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.user_id', $user->user_id)
            ->assertJsonPath('data.user.role', 'owner')
            ->assertJsonPath('data.owner.owner_id', $user->owner->owner_id);

        $this->withToken($login->json('data.token'))
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user_id', $user->user_id)
            ->assertJsonPath('data.owner.owner_id', $user->owner->owner_id);
    }

    public function test_login_rejects_a_wrong_password_and_an_admin_account(): void
    {
        $this->createOwner('owner-password@example.test');
        $admin = User::factory()->create([
            'email' => 'admin-login@example.test',
            'password' => 'secure-password',
            'role' => 'admin',
        ]);
        Admin::create([
            'user_id' => $admin->user_id,
            'role' => 'admin',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'owner-password@example.test',
            'password' => 'incorrect-password',
        ])->assertUnauthorized();

        $this->postJson('/api/auth/login', [
            'email' => 'admin-login@example.test',
            'password' => 'secure-password',
        ])->assertForbidden()
            ->assertJsonPath('message', 'Akun ini tidak memiliki akses Owner.');
    }

    public function test_login_rejects_an_inactive_owner(): void
    {
        $this->createOwner('inactive-owner@example.test', status: 'inactive');

        $this->postJson('/api/auth/login', [
            'email' => 'inactive-owner@example.test',
            'password' => 'secure-password',
        ])->assertForbidden()
            ->assertJsonPath('message', 'Akun tidak aktif.');
    }

    public function test_owner_can_logout_and_the_sanctum_token_is_revoked(): void
    {
        $this->createOwner('owner-logout@example.test');
        $token = $this->postJson('/api/auth/login', [
            'email' => 'owner-logout@example.test',
            'password' => 'secure-password',
        ])->json('data.token');

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        $tokenId = (int) explode('|', $token, 2)[0];
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
    }

    private function createOwner(string $email, string $status = 'active'): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'password' => 'secure-password',
            'role' => 'owner',
            'status' => $status,
        ]);
        $admin = Admin::create([
            'user_id' => $user->user_id,
            'role' => 'owner',
        ]);
        Owner::create([
            'nama_owners' => 'Owner Test',
            'email' => $email,
            'phone' => '081234567890',
            'admin_id' => $admin->admin_id,
        ]);

        return $user;
    }
}
