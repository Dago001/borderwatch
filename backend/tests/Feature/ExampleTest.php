<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Verifies the BORDERWATCH API health endpoint responds with HTTP 200,
     * live MySQL connectivity status, and a request correlation identifier.
     */
    public function test_api_health_endpoint_returns_ok_with_database_status(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response
            ->assertOk()
            ->assertHeader('X-Correlation-Id')
            ->assertJsonStructure(['status', 'timestamp', 'database'])
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database', 'ok');
    }
}
