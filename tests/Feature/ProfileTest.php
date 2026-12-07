<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProfileTest extends TestCase
{
    public function test_unused_account_endpoint_1_is_not_exposed(): void
    {
        $this->get('/profile')->assertNotFound();
        $this->assertGuest();
    }

    public function test_unused_account_endpoint_2_is_not_exposed(): void
    {
        $this->patch('/profile')->assertNotFound();
        $this->assertGuest();
    }

    public function test_unused_account_endpoint_3_is_not_exposed(): void
    {
        $this->delete('/profile')->assertNotFound();
        $this->assertGuest();
    }
}
