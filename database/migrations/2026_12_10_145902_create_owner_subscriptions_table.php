<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('owner_subscriptions', function (Blueprint $table) {
            $table->id('owner_subscription_id');
            $table->foreignId('owner_id')
                ->constrained('owners', 'owner_id')
                ->cascadeOnDelete();
            $table->string('plan');
            $table->decimal('amount', 10, 2);
            $table->string('status')->index();
            $table->boolean('is_transition')->default(false);
            $table->string('payment_proof_path')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('admins', 'admin_id')
                ->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->index(['owner_id', 'status', 'ends_at']);
            $table->timestamps();
        });

        $transitionStartsAt = now();
        $transitionEndsAt = $transitionStartsAt->copy()->addDays(30);

        DB::table('owners')
            ->select('owner_id')
            ->orderBy('owner_id')
            ->chunkById(100, function (Collection $owners) use (
                $transitionStartsAt,
                $transitionEndsAt
            ): void {
                $subscriptions = $owners->map(fn (object $owner): array => [
                    'owner_id' => $owner->owner_id,
                    'plan' => 'monthly',
                    'amount' => 0,
                    'status' => 'active',
                    'is_transition' => true,
                    'starts_at' => $transitionStartsAt,
                    'ends_at' => $transitionEndsAt,
                    'created_at' => $transitionStartsAt,
                    'updated_at' => $transitionStartsAt,
                ])->all();

                DB::table('owner_subscriptions')->insert($subscriptions);
            }, 'owner_id');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('owner_subscriptions');
    }
};
