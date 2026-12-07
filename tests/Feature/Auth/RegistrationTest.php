<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class RegistrationTest extends TestCase
{
    public function test_unused_account_endpoint_1_is_not_exposed(): void
    {
        $this->get('/register')->assertNotFound();
        $this->assertGuest();
    }

    public function test_unused_account_endpoint_2_is_not_exposed(): void
    {
        $this->post('/register')->assertNotFound();
        $this->assertGuest();
    }
}
