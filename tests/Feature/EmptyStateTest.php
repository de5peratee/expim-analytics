<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmptyStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_render_on_empty_database(): void
    {
        foreach (['/', '/operations', '/stock', '/system'] as $uri) {
            $this->get($uri)->assertOk();
        }

        $this->get('/?from=2026-12-01&until=2026-12-07')->assertOk()->assertSee('0 ₽');
    }
}
