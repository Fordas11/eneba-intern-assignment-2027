<?php

namespace Tests\Feature;

use Tests\TestCase;

class CorsTest extends TestCase
{
    private function allowedFor(string $origin): ?string
    {
        return $this->withHeaders(['Origin' => $origin])->getJson('/api/health')->headers->get('Access-Control-Allow-Origin');
    }

    public function test_the_configured_frontend_origin_is_allowed(): void
    {
        $this->assertSame('http://localhost:5173', $this->allowedFor('http://localhost:5173'));
    }

    public function test_vercel_deployment_urls_of_the_project_are_allowed(): void
    {
        foreach ([
            'https://eneba-intern-assignment-2027.vercel.app',
            'https://eneba-intern-assignment-2027-git-main-someone.vercel.app',
            'https://eneba-intern-assignment-2027-abc123-someone.vercel.app',
        ] as $origin) {
            $this->assertSame($origin, $this->allowedFor($origin), $origin);
        }
    }

    public function test_other_origins_get_no_cors_header(): void
    {
        foreach (['https://evil.example', 'https://eneba-intern-assignment-2027.vercel.app.evil.example', 'http://eneba-intern-assignment-2027.vercel.app'] as $origin) {
            $this->assertNotSame($origin, $this->allowedFor($origin), $origin);
        }
    }

    public function test_preflight_with_the_auth_header_is_answered(): void
    {
        $response = $this->call('OPTIONS', '/api/orders', server: [
            'HTTP_ORIGIN' => 'https://eneba-intern-assignment-2027-git-main-x.vercel.app',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type',
        ]);

        $response->assertNoContent();
        $this->assertSame('https://eneba-intern-assignment-2027-git-main-x.vercel.app', $response->headers->get('Access-Control-Allow-Origin'));
    }
}
