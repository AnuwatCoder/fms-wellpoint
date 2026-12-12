<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use SocialiteProviders\OpenIDConnect\Provider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_registration_starts_the_authentik_flow(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('redirect')
            ->once()
            ->andReturn(new RedirectResponse('https://auth.example.test/authorize'));

        Socialite::shouldReceive('driver')
            ->once()
            ->with('oidc_authentik')
            ->andReturn($provider);

        $this->get(route('register'))
            ->assertRedirect('https://auth.example.test/authorize');
    }
}
