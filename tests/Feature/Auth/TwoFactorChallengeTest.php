<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class TwoFactorChallengeTest extends TestCase
{
    public function test_local_two_factor_challenge_routes_are_not_registered(): void
    {
        $this->assertFalse(app('router')->has('two-factor.login'));
        $this->assertFalse(app('router')->has('two-factor.login.store'));
        $this->assertFalse(app('router')->has('two-factor.enable'));
    }
}
