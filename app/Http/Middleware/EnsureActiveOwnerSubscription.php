<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveOwnerSubscription
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $owner = $request->user()?->owner;

        abort_if(! $owner, 403, 'Data Owner tidak ditemukan.');

        $hasActiveSubscription = $owner->subscriptions()
            ->activeAt(now())
            ->exists();

        if (! $hasActiveSubscription) {
            return redirect()
                ->route('owner.subscription')
                ->with('warning', 'Langganan Anda telah berakhir. Silakan perpanjang untuk melanjutkan.');
        }

        return $next($request);
    }
}
