<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class GuestCheckoutConfigTest extends TestCase
{
    public function test_guests_must_verify_their_phone_by_default(): void
    {
        $this->getJson('/api/v1/customer/guest-checkout-config')
            ->assertOk()
            ->assertExactJson(['data' => ['otp_required' => true]]);
    }

    public function test_the_otp_step_can_be_switched_off(): void
    {
        config(['services.guest_checkout.otp_required' => false]);

        $this->getJson('/api/v1/customer/guest-checkout-config')
            ->assertOk()
            ->assertExactJson(['data' => ['otp_required' => false]]);
    }

    public function test_a_guest_order_needs_a_valid_bangladeshi_mobile_number(): void
    {
        $this->postJson('/api/v1/customer/gust-buy-now', ['phone' => '12345'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.phone.0', 'Enter a valid Bangladeshi mobile number (01XXXXXXXXX).');

        foreach (['01711223344', '8801711223344', '+8801711223344'] as $phone) {
            $this->postJson('/api/v1/customer/gust-buy-now', ['phone' => $phone])
                ->assertJsonMissingPath('errors.phone');
        }
    }
}
