<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    public function test_unused_account_endpoint_1_is_not_exposed(): void
    {
        $this->get('/confirm-password')->assertNotFound();
        $this->assertGuest();
    }

    public function test_unused_account_endpoint_2_is_not_exposed(): void
    {
        $this->post('/confirm-password')->assertNotFound();
        $this->assertGuest();
    }
}
