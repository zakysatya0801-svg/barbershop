<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Owner;
use App\Models\OwnerSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OwnerSubscriptionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_approve_a_pending_payment_and_start_one_month_of_access(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
        [, $owner] = $this->createOwner('owner');
        $adminUser = $this->createUserWithRole('admin');
        $subscription = OwnerSubscription::factory()->create([
            'owner_id' => $owner->owner_id,
            'payment_proof_path' => 'subscription-proofs/proof.jpg',
        ]);

        $response = $this->actingAs($adminUser)->post(
            route('admin.subscriptions.approve', $subscription)
        );

        $response->assertRedirectToRoute('admin.subscriptions.index')
            ->assertSessionHas('status');
        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('2026-12-10 12:00:00', $subscription->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-10 12:00:00', $subscription->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame($adminUser->admin->admin_id, $subscription->reviewed_by);
    }

    public function test_approval_extends_the_current_active_period_without_overlap(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
        $admin = $this->createUserWithRole('admin');
        [, $owner] = $this->createOwner('owner');
        $activeSubscription = OwnerSubscription::factory()->active()->create([
            'owner_id' => $owner->owner_id,
            'ends_at' => now()->addDays(20),
        ]);
        $pendingSubscription = OwnerSubscription::factory()->create([
            'owner_id' => $owner->owner_id,
            'payment_proof_path' => 'subscription-proofs/proof.jpg',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.subscriptions.approve', $pendingSubscription))
            ->assertRedirectToRoute('admin.subscriptions.index');

        $pendingSubscription->refresh();
        $this->assertSame(
            $activeSubscription->ends_at->format('Y-m-d H:i:s'),
            $pendingSubscription->starts_at->format('Y-m-d H:i:s')
        );
        $this->assertSame(
            '2027-01-30 12:00:00',
            $pendingSubscription->ends_at->format('Y-m-d H:i:s')
        );
    }

    public function test_owner_cannot_approve_a_subscription_payment(): void
    {
        $ownerUser = $this->createUserWithRole('owner');
        $owner = Owner::query()->create([
            'admin_id' => $ownerUser->admin->admin_id,
            'nama_owners' => 'Owner '.$ownerUser->user_id,
            'email' => $ownerUser->email,
            'phone' => '081234567890',
        ]);
        $subscription = OwnerSubscription::factory()->create([
            'owner_id' => $owner->owner_id,
        ]);

        $this->actingAs($ownerUser)
            ->post(route('admin.subscriptions.approve', $subscription))
            ->assertRedirectToRoute('client.dashboard');
        $this->assertDatabaseHas('owner_subscriptions', [
            'owner_subscription_id' => $subscription->owner_subscription_id,
            'status' => 'pending',
        ]);
    }

    public function test_admin_can_replace_the_qris_image_used_by_owners(): void
    {
        $admin = $this->createUserWithRole('admin');
        Storage::fake('public');

        $this->actingAs($admin)
            ->post(route('admin.subscriptions.qris.update'), [
                'qris_image' => UploadedFile::fake()->image('merchant.png'),
            ])
            ->assertRedirectToRoute('admin.subscriptions.index')
            ->assertSessionHas('status');

        Storage::disk('public')->assertExists('subscriptions/merchant-qris.png');
    }

    public function test_admin_sees_pending_payment_time_in_western_indonesia_time(): void
    {
        $admin = $this->createUserWithRole('admin');
        [, $owner] = $this->createOwner('owner');
        OwnerSubscription::factory()->create([
            'owner_id' => $owner->owner_id,
            'created_at' => '2026-12-13 06:58:00',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.subscriptions.index'))
            ->assertOk()
            ->assertSee('13-12-2026 13:58');
    }

    public function test_admin_can_upload_a_jpeg_qris_and_owners_can_view_it(): void
    {
        $admin = $this->createUserWithRole('admin');
        [$ownerUser] = $this->createOwner('owner');
        Storage::fake('public');
        Storage::disk('public')->put('subscriptions/merchant-qris.png', 'old QRIS');

        $this->actingAs($admin)
            ->post(route('admin.subscriptions.qris.update'), [
                'qris_image' => UploadedFile::fake()->image('merchant.jpg'),
            ])
            ->assertRedirectToRoute('admin.subscriptions.index')
            ->assertSessionHas('status');

        Storage::disk('public')->assertExists('subscriptions/merchant-qris.jpg');
        Storage::disk('public')->assertMissing('subscriptions/merchant-qris.png');

        $this->actingAs($ownerUser)
            ->get(route('owner.subscription'))
            ->assertOk()
            ->assertSee(Storage::disk('public')->url('subscriptions/merchant-qris.jpg'), false);
    }

    public function test_admin_cannot_upload_a_non_image_qris_file(): void
    {
        $admin = $this->createUserWithRole('admin');
        Storage::fake('public');

        $this->actingAs($admin)
            ->post(route('admin.subscriptions.qris.update'), [
                'qris_image' => UploadedFile::fake()->create('merchant.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('qris_image');

        Storage::disk('public')->assertDirectoryEmpty('subscriptions');
    }

    public function test_admin_must_provide_a_reason_when_rejecting_payment(): void
    {
        $admin = $this->createUserWithRole('admin');
        [, $owner] = $this->createOwner('owner');
        $subscription = OwnerSubscription::factory()->create([
            'owner_id' => $owner->owner_id,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.subscriptions.reject', $subscription), [])
            ->assertSessionHasErrors([
                'rejection_reason' => 'Alasan penolakan wajib diisi.',
            ]);
        $this->assertDatabaseHas('owner_subscriptions', [
            'owner_subscription_id' => $subscription->owner_subscription_id,
            'status' => 'pending',
        ]);
    }

    public function test_admin_can_reject_a_payment_and_the_reason_is_visible_to_the_owner(): void
    {
        $admin = $this->createUserWithRole('admin');
        [$ownerUser, $owner] = $this->createOwner('owner');
        $subscription = OwnerSubscription::factory()->create([
            'owner_id' => $owner->owner_id,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.subscriptions.reject', $subscription), [
                'rejection_reason' => 'Nominal transfer tidak sesuai.',
            ])
            ->assertRedirectToRoute('admin.subscriptions.index')
            ->assertSessionHas('status');

        $this->assertDatabaseHas('owner_subscriptions', [
            'owner_subscription_id' => $subscription->owner_subscription_id,
            'status' => 'rejected',
            'rejection_reason' => 'Nominal transfer tidak sesuai.',
        ]);
        $this->actingAs($ownerUser)
            ->get(route('owner.subscription'))
            ->assertOk()
            ->assertSee('Nominal transfer tidak sesuai.');
    }

    public function test_owner_cannot_access_an_uploaded_payment_proof(): void
    {
        [$ownerUser, $owner] = $this->createOwner('owner');
        $subscription = OwnerSubscription::factory()->create([
            'owner_id' => $owner->owner_id,
            'payment_proof_path' => 'subscription-proofs/private-proof.jpg',
        ]);

        $this->actingAs($ownerUser)
            ->get(route('admin.subscriptions.proof', $subscription))
            ->assertRedirectToRoute('client.dashboard');
    }

    public function test_admin_can_view_a_private_payment_proof(): void
    {
        $admin = $this->createUserWithRole('admin');
        [, $owner] = $this->createOwner('owner');
        $proof = UploadedFile::fake()->image('private-proof.jpg');
        $subscription = OwnerSubscription::factory()->create([
            'owner_id' => $owner->owner_id,
            'payment_proof_path' => 'subscription-proofs/private-proof.jpg',
        ]);
        Storage::fake('local');
        Storage::disk('local')->put(
            $subscription->payment_proof_path,
            $proof->get()
        );

        $this->actingAs($admin)
            ->get(route('admin.subscriptions.proof', $subscription))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Content-Disposition', 'inline')
            ->assertHeader('Cache-Control', 'must-revalidate, no-cache, no-store, private')
            ->assertHeader('Pragma', 'no-cache');
    }

    public function test_admin_can_preview_uploaded_payment_proof_in_the_pending_list(): void
    {
        $admin = $this->createUserWithRole('admin');
        [, $owner] = $this->createOwner('owner');
        $subscription = OwnerSubscription::factory()->create([
            'owner_id' => $owner->owner_id,
            'payment_proof_path' => 'subscription-proofs/private-proof.jpg',
        ]);
        Storage::fake('local');
        Storage::disk('local')->put(
            $subscription->payment_proof_path,
            UploadedFile::fake()->image('private-proof.jpg')->get()
        );
        $proofUrl = route('admin.subscriptions.proof', [
            'ownerSubscription' => $subscription,
            'v' => $subscription->updated_at->timestamp,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.subscriptions.index'))
            ->assertOk()
            ->assertSee('src="'.$proofUrl.'"', false)
            ->assertSee('alt="Pratinjau bukti pembayaran '.$owner->nama_owners.'"', false);
    }

    private function createUserWithRole(string $role): User
    {
        $user = User::factory()->create();
        Admin::query()->create([
            'user_id' => $user->user_id,
            'role' => $role,
        ]);

        return $user->load('admin');
    }

    /**
     * @return array{0: User, 1: Owner}
     */
    private function createOwner(string $role): array
    {
        $user = $this->createUserWithRole($role);
        $owner = Owner::query()->create([
            'admin_id' => $user->admin->admin_id,
            'nama_owners' => 'Owner '.$user->user_id,
            'email' => $user->email,
            'phone' => '081234567890',
        ]);

        return [$user, $owner];
    }
}
