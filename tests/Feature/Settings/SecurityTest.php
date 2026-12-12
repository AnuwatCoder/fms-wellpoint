<?php

namespace Tests\Feature\Settings;

use Tests\TestCase;

class SecurityTest extends TestCase
{
    public function test_local_security_and_passkey_routes_are_not_registered(): void
    {
        $this->assertFalse(app('router')->has('security.edit'));
        $this->assertFalse(app('router')->has('passkey.login-options'));
        $this->assertFalse(app('router')->has('passkey.login'));
        $this->assertFalse(app('router')->has('passkey.registration-options'));
        $this->assertFalse(app('router')->has('passkey.store'));
    }
}
