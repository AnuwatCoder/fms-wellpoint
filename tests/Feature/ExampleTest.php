<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_presents_the_health_bank_and_phase_boundary(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('ทุกก้าวมีความหมาย')
            ->assertSee('ข้อมูลสุขภาพเป็นของคุณ')
            ->assertSee('Phase 3');
    }
}
