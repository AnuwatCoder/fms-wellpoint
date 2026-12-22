<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoadingScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_loading_screen_is_rendered_on_the_welcome_page(): void
    {
        $response = $this->get(route('home'));

        $response
            ->assertOk()
            ->assertSee('data-app-loading-screen', false)
            ->assertSee('กำลังเตรียมพื้นที่สุขภาพของคุณ')
            ->assertSee('ขยับร่างกายกันอีกนิด แล้วไปสะสมทุกก้าวด้วยกัน');
    }

    public function test_loading_screen_is_rendered_on_the_authentication_pages(): void
    {
        $response = $this->get(route('login'));

        $response
            ->assertOk()
            ->assertSee('data-app-loading-screen', false)
            ->assertSee('x-cloak', false)
            ->assertSee('กำลังโหลด WellPoint');
    }

    public function test_loading_screen_is_rendered_inside_the_authenticated_application(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response
            ->assertOk()
            ->assertSee('data-app-loading-screen', false)
            ->assertSee('กำลังเตรียมพื้นที่สุขภาพของคุณ');
    }
}
