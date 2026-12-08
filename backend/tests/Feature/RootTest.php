<?php

namespace Tests\Feature;

use Tests\TestCase;

class RootTest extends TestCase
{
    public function test_root_returns_api_info_json(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertExactJson(['name' => 'KeyBazaar API', 'health' => '/api/health']);
    }
}
