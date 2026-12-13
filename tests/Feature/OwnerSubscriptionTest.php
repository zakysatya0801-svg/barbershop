<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\GoBarberShop;
use App\Models\Owner;
use App\Models\OwnerSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OwnerSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_owner_registration_starts_a_30_day_free_trial(): void
    {
        $this->travelTo('2026-12-10 12:00:00');

        $this->post(route('register.process'), [
            'name' => 'New Trial Owner',
            'email' => 'trial-owner@example.com',
            'phone' => '081234567890',
            'password' => 'secure-password',
            'password_confirmation' => 'secure-password',
        ])->assertRedirectToRoute('home');

        $owner = Owner::query()
            ->where('email', 'trial-owner@example.com')
            ->firstOrFail();
        $trial = $owner->subscriptions()->sole();

        $this->assertSame('active', $trial->status);
        $this->assertSame('0.00', $trial->amount);
        $this->assertTrue($trial->is_trial);
        $this->assertSame('2026-12-10 12:00:00', $trial->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-09 12:00:00', $trial->ends_at->format('Y-m-d H:i:s'));
    }

    public function test_owner_sees_subscription_payment_form_while_free_trial_is_active(): void
    {
        [$user, $owner] = $this->createOwner();
        OwnerSubscription::factory()->active()->create([
            'owner_id' => $owner->owner_id,
            'amount' => 0,
            'is_trial' => true,
        ]);
        Storage::fake('public');
        Storage::disk('public')->put(
            OwnerSubscription::QRIS_IMAGE_PATH,
            'configured qris image'
        );

        $this->actingAs($user)
            ->get(route('owner.subscription'))
            ->assertOk()
            ->assertSee('Uji coba gratis 30 hari aktif')
            ->assertDontSee('Berlangganan Sekarang')
            ->assertSee('Kirim bukti pembayaran untuk berlangganan');
    }

    public function test_owner_sees_pending_payment_time_in_western_indonesia_time(): void
    {
        [$user, $owner] = $this->createOwner();
        OwnerSubscription::factory()->create([
            'owner_id' => $owner->owner_id,
            'created_at' => '2026-12-13 06:58:00',
        ]);

        $this->actingAs($user)
            ->get(route('owner.subscription'))
            ->assertOk()
            ->assertSee('Bukti pembayaran tanggal')
            ->assertSee('13-12-2026 13:58')
            ->assertSee('sedang menunggu konfirmasi admin.');
    }

    public function test_owner_can_submit_qris_proof_for_the_fixed_monthly_price(): void
    {
        [$user, $owner] = $this->createOwner();
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put(
            'subscriptions/merchant-qris.png',
            'configured qris image'
        );

        $response = $this->actingAs($user)->post(
            route('owner.subscription.store'),
            [
                'payment_proof' => UploadedFile::fake()->image('proof.jpg'),
                'amount' => 1,
                'plan' => 'yearly',
            ]
        );

        $response->assertRedirectToRoute('owner.subscription')
            ->assertSessionHas('success');

        $subscription = OwnerSubscription::query()->sole();
        $this->assertSame('50000.00', $subscription->amount);
        $this->assertSame('monthly', $subscription->plan);
        $this->assertSame('pending', $subscription->status);
        $this->assertSame($owner->owner_id, $subscription->owner_id);
        Storage::disk('local')->assertExists($subscription->payment_proof_path);
    }

    public function test_owner_cannot_submit_another_payment_while_confirmation_is_pending(): void
    {
        [$user, $owner] = $this->createOwner();
        OwnerSubscription::factory()->create(['owner_id' => $owner->owner_id]);
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put(
            'subscriptions/merchant-qris.png',
            'configured qris image'
        );

        $response = $this->actingAs($user)->from(route('owner.subscription'))->post(
            route('owner.subscription.store'),
            ['payment_proof' => UploadedFile::fake()->image('proof.jpg')]
        );

        $response->assertRedirectToRoute('owner.subscription')
            ->assertSessionHasErrors([
                'payment_proof' => 'Pembayaran Anda masih menunggu konfirmasi admin.',
            ]);
        $this->assertDatabaseCount('owner_subscriptions', 1);
        $this->assertSame([], Storage::disk('local')->allFiles('subscription-proofs'));
    }

    public function test_owner_is_redirected_to_subscription_page_after_expiry(): void
    {
        [$user, $owner] = $this->createOwner();
        OwnerSubscription::factory()->create([
            'owner_id' => $owner->owner_id,
            'status' => 'active',
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subSecond(),
        ]);

        $this->actingAs($user)
            ->get(route('owner.booking'))
            ->assertRedirectToRoute('owner.subscription')
            ->assertSessionHas('warning');
    }

    public function test_dashboard_warns_owner_seven_days_before_expiry(): void
    {
        [$user, $owner] = $this->createOwner();
        OwnerSubscription::factory()->create([
            'owner_id' => $owner->owner_id,
            'status' => 'active',
            'starts_at' => now()->subDays(23),
            'ends_at' => now()->addDays(7),
        ]);

        $this->actingAs($user)
            ->get(route('owner.dashboard'))
            ->assertOk()
            ->assertSee('Langganan Anda akan berakhir')
            ->assertSee(route('owner.subscription'), false);
    }

    public function test_new_booking_is_forbidden_when_shop_owner_has_no_active_subscription(): void
    {
        [, $owner] = $this->createOwner();
        $shop = $this->createShop($owner);

        $this->get(route('booking', $shop->go_barbershop_id))
            ->assertForbidden();
    }

    public function test_customer_can_start_booking_while_shop_owner_subscription_is_active(): void
    {
        [, $owner] = $this->createOwner();
        $shop = $this->createShop($owner);
        OwnerSubscription::factory()->active()->create([
            'owner_id' => $owner->owner_id,
        ]);

        $this->get(route('booking', $shop->go_barbershop_id))
            ->assertOk();
    }

    /**
     * @return array{0: User, 1: Owner}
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

        return [$user, $owner];
    }

    private function createShop(Owner $owner): GoBarberShop
    {
        return GoBarberShop::query()->create([
            'owner_id' => $owner->owner_id,
            'barbershop_name' => 'Barbershop '.$owner->owner_id,
            'open_time' => '09:00:00',
            'close_time' => '18:00:00',
        ]);
    }
}
