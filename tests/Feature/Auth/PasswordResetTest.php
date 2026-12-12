<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    public function test_local_password_reset_routes_are_not_registered(): void
    {
        $this->assertFalse(app('router')->has('password.request'));
        $this->assertFalse(app('router')->has('password.email'));
        $this->assertFalse(app('router')->has('password.reset'));
        $this->assertFalse(app('router')->has('password.store'));
    }
}
