<?php

namespace App\Modules\Payments\Services;

use App\Models\Admin;
use App\Models\Owner;
use App\Models\OwnerSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageOwnerSubscriptions
{
    public function startFreeTrial(Owner $owner): OwnerSubscription /* membuat uji coba gratis: aktif, bernilai Rp0, dan berakhir 30 hari kemudian */
    {
        $startsAt = now();

        return $owner->subscriptions()->create([
            'plan' => 'monthly',
            'amount' => 0,
            'status' => 'active',
            'is_trial' => true,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays(30),
        ]);
    }
/* membuat pengajuan paket bulanan berstatus pending. Harganya diambil dari konstanta harga, bukan dari nilai yang dikirim formulir. Service juga mencegah owner mengirim pengajuan baru saat masih ada pengajuan yang menunggu */
    public function requestMonthlySubscription(
        Owner $owner,
        string $paymentProofPath
    ): OwnerSubscription {
        return DB::transaction(function () use (
            $owner,
            $paymentProofPath
        ): OwnerSubscription {
            $lockedOwner = Owner::query()
                ->whereKey($owner->owner_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOwner->subscriptions()->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages([
                    'payment_proof' => 'Pembayaran Anda masih menunggu konfirmasi admin.',
                ]);
            }

            return $lockedOwner->subscriptions()->create([
                'plan' => 'monthly',
                'amount' => OwnerSubscription::MONTHLY_PRICE,
                'status' => 'pending',
                'payment_proof_path' => $paymentProofPath,
            ]);
        });
    }
/* menangani persetujuan admin. Langganan dimulai sekarang, atau setelah langganan aktif sebelumnya berakhir, lalu berlaku satu bulan */
    public function approve(
        OwnerSubscription $subscription,
        Admin $admin
    ): OwnerSubscription {
        return DB::transaction(function () use (
            $subscription,
            $admin
        ): OwnerSubscription {
            $owner = Owner::query()
                ->whereKey($subscription->owner_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedSubscription = OwnerSubscription::query()
                ->whereKey($subscription->owner_subscription_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensurePending($lockedSubscription);

            $currentSubscription = $owner->subscriptions()
                ->activeAt(now())
                ->orderByDesc('ends_at')
                ->lockForUpdate()
                ->first();

            $startsAt = $currentSubscription?->ends_at
                ?? now();

            $lockedSubscription->forceFill([
                'status' => 'active',
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->copy()->addMonthNoOverflow(),
                'reviewed_by' => $admin->admin_id,
                'reviewed_at' => now(),
            ])->save();

            return $lockedSubscription;
        });
    }
/* menangani penolakan dan menyimpan alasannya */
    public function reject(
        OwnerSubscription $subscription,
        Admin $admin,
        string $reason
    ): OwnerSubscription {
        return DB::transaction(function () use (
            $subscription,
            $admin,
            $reason
        ): OwnerSubscription {
            Owner::query()
                ->whereKey($subscription->owner_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedSubscription = OwnerSubscription::query()
                ->whereKey($subscription->owner_subscription_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensurePending($lockedSubscription);

            $lockedSubscription->forceFill([
                'status' => 'rejected',
                'reviewed_by' => $admin->admin_id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ])->save();

            return $lockedSubscription;
        });
    }
/*  memastikan pengajuan yang sudah diproses tidak diproses ulang */
    private function ensurePending(OwnerSubscription $subscription): void
    {
        if ($subscription->status !== 'pending') {
            throw ValidationException::withMessages([
                'subscription' => 'Pengajuan ini sudah diproses sebelumnya.',
            ]);
        }
    }
}
