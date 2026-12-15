<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Owner;
use App\Models\OwnerSubscription;
use App\Modules\Payments\Services\ManageOwnerSubscriptions;
use App\Modules\Payments\Services\OwnerSubscriptionQrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class OwnerSubscriptionController extends Controller
{
    public function show(Request $request, OwnerSubscriptionQrCode $qris): View /* menyiapkan data langganan aktif, pengajuan yang menunggu, riwayat, harga, dan URL QRIS untuk tampilan */
    {
        $owner = $this->owner($request);
        $qrisImagePath = $qris->imagePath();

        return view('owner.subscriptions.show', [
            'owner' => $owner,
            'activeSubscription' => $owner->subscriptions()
                ->activeAt(now())
                ->latest('ends_at')
                ->first(),
            'pendingSubscription' => $owner->subscriptions()
                ->where('status', 'pending')
                ->latest('created_at')
                ->latest('owner_subscription_id')
                ->first(),
            'subscriptions' => $owner->subscriptions()
                ->latest('created_at')
                ->latest('owner_subscription_id')
                ->limit(10)
                ->get(),
            'qrisImageUrl' => $qrisImagePath
                ? Storage::disk('public')->url($qrisImagePath)
                : null,
            'monthlyPrice' => OwnerSubscription::MONTHLY_PRICE,
        ]);
    }
/* memeriksa bukti harus berupa gambar JPG/JPEG/PNG/WEBP berukuran maksimal 5 MB */
    public function store(
        Request $request,
        ManageOwnerSubscriptions $manageOwnerSubscriptions,
        OwnerSubscriptionQrCode $qris
    ): RedirectResponse {
        $validated = $request->validate([
            'payment_proof' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ], [
            'payment_proof.required' => 'Bukti pembayaran QRIS wajib diunggah.',
            'payment_proof.image' => 'Bukti pembayaran harus berupa gambar.',
            'payment_proof.mimes' => 'Bukti pembayaran harus berformat JPG, PNG, atau WEBP.',
            'payment_proof.max' => 'Ukuran bukti pembayaran maksimal 5 MB.',
        ]);

        if (! $qris->imagePath()) {
            return back()
                ->withErrors([
                    'payment_proof' => 'QRIS GoBarber belum tersedia. Silakan hubungi admin.',
                ])
                ->withInput();
        }

        $paymentProofPath = $validated['payment_proof']->store(
            'subscription-proofs',
            'local'
        );

        if (! is_string($paymentProofPath)) {
            throw new RuntimeException('Bukti pembayaran gagal disimpan.');
        }

        try {
            $manageOwnerSubscriptions->requestMonthlySubscription(
                $this->owner($request),
                $paymentProofPath
            );
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($paymentProofPath);

            throw $exception;
        }

        return redirect()
            ->route('owner.subscription')
            ->with('success', 'Bukti pembayaran berhasil dikirim dan sedang menunggu konfirmasi admin.');
    }

    private function owner(Request $request): Owner
    {
        $owner = $request->user()?->owner;

        abort_if(! $owner, 403, 'Data Owner tidak ditemukan.');

        return $owner;
    }
}
