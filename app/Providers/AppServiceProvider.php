<?php

namespace App\Providers;

use App\Http\Middleware\AssignTestingRequestId;
use App\Support\ShopContext;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: satu instance per request/job; di-reset pada lifecycle berikutnya
        $this->app->scoped(
            TenantContext::class,
            fn (): TenantContext => new TenantContext,
        );
        $this->app->scoped(
            ShopContext::class,
            fn (): ShopContext => new ShopContext,
        );
    }

    public function boot(): void
    {
        if (! $this->app->environment('testing')) {
            return;
        }

        Event::listen(
            RequestHandled::class,
            static function (RequestHandled $event): void {
                $requestId = $event->request->attributes->get(
                    AssignTestingRequestId::ATTRIBUTE
                );

                if (! is_string($requestId) || $requestId === '') {
                    $requestId = (string) Str::uuid();
                }

                $event->response->headers->set('X-Request-ID', $requestId);

                Log::channel('testing_requests')->info('http_request_handled', [
                    'request_id' => $requestId,
                    'method' => $event->request->method(),
                    'path' => $event->request->getPathInfo(),
                    'status' => $event->response->getStatusCode(),
                    'timestamp' => now()->toIso8601String(),
                ]);
            }
        );
    }
}
