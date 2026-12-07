<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    public function test_unused_account_endpoint_1_is_not_exposed(): void
    {
        $this->get('/login')->assertNotFound();
        $this->assertGuest();
    }

    public function test_unused_account_endpoint_2_is_not_exposed(): void
    {
        $this->post('/login')->assertNotFound();
        $this->assertGuest();
    }

    public function test_unused_account_endpoint_3_is_not_exposed(): void
    {
        $this->post('/logout')->assertNotFound();
        $this->assertGuest();
    }
}
