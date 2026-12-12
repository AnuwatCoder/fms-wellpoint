<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    public function test_local_password_confirmation_is_not_registered(): void
    {
        $this->assertFalse(app('router')->has('password.confirm'));
        $this->assertFalse(app('router')->has('password.confirmation'));
    }
}
