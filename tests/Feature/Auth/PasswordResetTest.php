<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    public function test_unused_account_endpoint_1_is_not_exposed(): void
    {
        $this->get('/forgot-password')->assertNotFound();
        $this->assertGuest();
    }

    public function test_unused_account_endpoint_2_is_not_exposed(): void
    {
        $this->post('/forgot-password')->assertNotFound();
        $this->assertGuest();
    }

    public function test_unused_account_endpoint_3_is_not_exposed(): void
    {
        $this->get('/reset-password/test-token')->assertNotFound();
        $this->assertGuest();
    }

    public function test_unused_account_endpoint_4_is_not_exposed(): void
    {
        $this->post('/reset-password')->assertNotFound();
        $this->assertGuest();
    }
}
