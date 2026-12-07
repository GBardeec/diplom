<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    public function test_unused_account_endpoint_1_is_not_exposed(): void
    {
        $this->get('/verify-email')->assertNotFound();
        $this->assertGuest();
    }

    public function test_unused_account_endpoint_2_is_not_exposed(): void
    {
        $this->get('/verify-email/1/test-hash')->assertNotFound();
        $this->assertGuest();
    }

    public function test_unused_account_endpoint_3_is_not_exposed(): void
    {
        $this->post('/email/verification-notification')->assertNotFound();
        $this->assertGuest();
    }
}
