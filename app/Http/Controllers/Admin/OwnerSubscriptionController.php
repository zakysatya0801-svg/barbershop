<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OwnerSubscription;
use App\Modules\Payments\Services\ManageOwnerSubscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OwnerSubscriptionController extends Controller
{
    public function index(): View
    {
        return view('pages.admin.subscriptions.index', [
            'pendingSubscriptions' => OwnerSubscription::query()
                ->with('owner')
                ->where('status', 'pending')
                ->orderBy('created_at')
                ->orderBy('owner_subscription_id')
                ->get(),
            'qrisImageUrl' => Storage::disk('public')->exists(OwnerSubscription::QRIS_IMAGE_PATH)
                ? Storage::disk('public')->url(OwnerSubscription::QRIS_IMAGE_PATH)
                : null,
            'monthlyPrice' => OwnerSubscription::MONTHLY_PRICE,
        ]);
    }

    public function proof(OwnerSubscription $ownerSubscription): StreamedResponse
    {
        abort_if(
            ! $ownerSubscription->payment_proof_path
            || ! Storage::disk('local')->exists($ownerSubscription->payment_proof_path),
            404
        );

        return Storage::disk('local')->response(
            $ownerSubscription->payment_proof_path
        );
    }

    public function updateQris(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'qris_image' => [
                'required',
                'image',
                'mimes:png',
                'max:5120',
            ],
        ], [
            'qris_image.required' => 'Gambar QRIS wajib diunggah.',
            'qris_image.image' => 'File QRIS harus berupa gambar.',
            'qris_image.mimes' => 'Gambar QRIS harus berformat PNG.',
            'qris_image.max' => 'Ukuran gambar QRIS maksimal 5 MB.',
        ]);

        $storedPath = $validated['qris_image']->storeAs(
            'subscriptions',
            basename(OwnerSubscription::QRIS_IMAGE_PATH),
            'public'
        );

        if (! is_string($storedPath)) {
            throw new RuntimeException('Gambar QRIS gagal disimpan.');
        }

        return redirect()
            ->route('admin.subscriptions.index')
            ->with('status', 'QRIS GoBarber berhasil diperbarui.');
    }

    public function approve(
        Request $request,
        OwnerSubscription $ownerSubscription,
        ManageOwnerSubscriptions $manageOwnerSubscriptions
    ): RedirectResponse {
        $admin = $request->user()?->admin;

        abort_if(! $admin, 403, 'Data Admin tidak ditemukan.');

        $manageOwnerSubscriptions->approve(
            $ownerSubscription,
            $admin
        );

        return redirect()
            ->route('admin.subscriptions.index')
            ->with('status', 'Pembayaran berhasil dikonfirmasi dan langganan diaktifkan.');
    }

    public function reject(
        Request $request,
        OwnerSubscription $ownerSubscription,
        ManageOwnerSubscriptions $manageOwnerSubscriptions
    ): RedirectResponse {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
            'rejection_reason.max' => 'Alasan penolakan maksimal 500 karakter.',
        ]);

        $admin = $request->user()?->admin;

        abort_if(! $admin, 403, 'Data Admin tidak ditemukan.');

        $manageOwnerSubscriptions->reject(
            $ownerSubscription,
            $admin,
            $validated['rejection_reason']
        );

        return redirect()
            ->route('admin.subscriptions.index')
            ->with('status', 'Pengajuan pembayaran ditolak.');
    }
}
