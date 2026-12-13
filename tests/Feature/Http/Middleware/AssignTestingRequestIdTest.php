<?php

namespace Tests\Feature\Http\Middleware;

use Illuminate\Support\Facades\Log;
use Mockery;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

class AssignTestingRequestIdTest extends TestCase
{
    public function test_testing_requests_are_assigned_ids_and_log_only_safe_metadata(): void
    {
        $loggedContext = null;
        $logger = Mockery::mock(LoggerInterface::class);

        $logger->shouldReceive('info')
            ->once()
            ->with(
                'http_request_handled',
                Mockery::on(function (array $context) use (&$loggedContext): bool {
                    $loggedContext = $context;

                    return true;
                })
            );

        Log::shouldReceive('channel')
            ->once()
            ->with('testing_requests')
            ->andReturn($logger);

        $response = $this->get('/up?private=query-value');

        $response->assertOk()->assertHeader('X-Request-ID');

        $this->assertIsArray($loggedContext);
        $this->assertSame(
            ['request_id', 'method', 'path', 'status', 'timestamp'],
            array_keys($loggedContext)
        );
        $this->assertSame(
            $response->headers->get('X-Request-ID'),
            $loggedContext['request_id']
        );
        $this->assertSame('GET', $loggedContext['method']);
        $this->assertSame('/up', $loggedContext['path']);
        $this->assertSame(200, $loggedContext['status']);
        $this->assertNotSame('', $loggedContext['timestamp']);
        $this->assertStringNotContainsString(
            'private=query-value',
            json_encode($loggedContext)
        );
    }
}
