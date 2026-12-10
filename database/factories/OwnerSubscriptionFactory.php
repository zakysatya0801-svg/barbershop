<?php

namespace Database\Factories;

use App\Models\Owner;
use App\Models\OwnerSubscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OwnerSubscription>
 */
class OwnerSubscriptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_id' => Owner::query()->firstOrFail()->owner_id,
            'plan' => 'monthly',
            'amount' => OwnerSubscription::MONTHLY_PRICE,
            'status' => 'pending',
            'is_transition' => false,
            'payment_proof_path' => null,
            'starts_at' => null,
            'ends_at' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'rejection_reason' => null,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (): array => [
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);
    }

    public function transition(): static
    {
        return $this->state(fn (): array => [
            'amount' => 0,
            'status' => 'active',
            'is_transition' => true,
            'starts_at' => now(),
            'ends_at' => now()->addDays(30),
        ]);
    }
}
