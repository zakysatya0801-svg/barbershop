<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\GoBarberShop;
use App\Modules\Admin\Services\GenerateBarbershopQr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OwnerBarbershopQrCodeController extends Controller
{
    public function store(
        Request $request,
        GoBarberShop $barbershop,
        GenerateBarbershopQr $generateBarbershopQr
    ): RedirectResponse {
        $owner = $request->user()?->owner;

        abort_if(! $owner, 403, 'Data Owner tidak ditemukan.');

        $ownedBarbershop = $owner->goBarberShops()
            ->where('go_barbershop_id', $barbershop->go_barbershop_id)
            ->firstOrFail();

        $generateBarbershopQr->handle($ownedBarbershop);

        return redirect()
            ->route('client.dashboard')
            ->with(
                'status',
                'QR Code untuk '.$ownedBarbershop->barbershop_name.' berhasil dibuat.'
            );
    }
}
