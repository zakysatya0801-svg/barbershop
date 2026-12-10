<?php

namespace App\Http\Middleware;

use App\Models\GoBarberShop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureShopSubscription
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $shop = GoBarberShop::query()
            ->with('owner')
            ->whereKey($request->route('shop'))
            ->firstOrFail();

        $hasActiveSubscription = $shop->owner?->subscriptions()
            ->activeAt(now())
            ->exists() ?? false;

        abort_if(
            ! $hasActiveSubscription,
            403,
            'Booking untuk barbershop ini sedang dinonaktifkan karena langganan tidak aktif.'
        );

        return $next($request);
    }
}
