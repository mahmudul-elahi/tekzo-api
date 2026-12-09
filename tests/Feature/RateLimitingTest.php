<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RateLimitingTest extends TestCase
{
    public function test_auth_rate_limiter_throttles_excessive_login_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'test@example.com',
                'password' => 'secret123',
            ]);
        }

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'test@example.com',
            'password' => 'secret123',
        ]);

        $response->assertStatus(429);
    }

    public function test_invoice_tracking_rate_limiter_throttles_excessive_requests(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/order-tracking', [
                'order_id' => 'ORD-12345',
            ]);
        }

        $response = $this->postJson('/api/v1/order-tracking', [
            'order_id' => 'ORD-12345',
        ]);

        $response->assertStatus(429);
    }

    private const string INTERNAL_TOKEN = 'test-internal-token';

    /** Headers the Next.js server sends when proxying a visitor's request. */
    private function proxied(string $clientIp, ?string $token = self::INTERNAL_TOKEN): array
    {
        return array_filter([
            'X-Internal-Token' => $token,
            'X-Client-IP' => $clientIp,
        ]);
    }

    private function sendOtp(string $phone, array $headers): TestResponse
    {
        return $this->postJson('/api/v1/customer/gust-phone-verify-request', ['phone_number' => $phone], $headers);
    }

    public function test_otp_send_limit_is_per_visitor_when_proxied_by_the_website(): void
    {
        config(['services.internal_api.token' => self::INTERNAL_TOKEN]);

        // Every checkout reaches the API from the website server's IP; each
        // visitor still gets their own allowance.
        for ($i = 0; $i < 5; $i++) {
            $status = $this->sendOtp('0171100000'.$i, $this->proxied('203.0.113.'.($i + 1)))->status();
            $this->assertNotSame(429, $status);
        }
    }

    private function phone(int $i): string
    {
        return sprintf('017110000%02d', $i);
    }

    public function test_otp_send_still_limits_one_visitor_behind_the_website(): void
    {
        config(['services.internal_api.token' => self::INTERNAL_TOKEN]);

        // Ten different numbers from one connection are fine (shared mobile IPs)...
        for ($i = 0; $i < 10; $i++) {
            $this->assertNotSame(429, $this->sendOtp($this->phone($i), $this->proxied('203.0.113.7'))->status());
        }

        // ...the eleventh is not.
        $this->sendOtp($this->phone(99), $this->proxied('203.0.113.7'))
            ->assertStatus(429)
            ->assertJsonPath('message', 'Too many OTP requests from this connection. Please wait 10 minutes and try again.');
    }

    public function test_one_number_gets_at_most_three_codes_whatever_the_connection(): void
    {
        config(['services.internal_api.token' => self::INTERNAL_TOKEN]);

        for ($i = 0; $i < 3; $i++) {
            $this->assertNotSame(429, $this->sendOtp('01711000001', $this->proxied('203.0.113.'.($i + 1)))->status());
        }

        $this->sendOtp('01711000001', $this->proxied('203.0.113.50'))
            ->assertStatus(429)
            ->assertJsonPath('message', 'Too many OTP requests for this number. Please wait 10 minutes and try again.');
    }

    public function test_forwarded_client_ip_is_ignored_without_a_valid_internal_token(): void
    {
        config(['services.internal_api.token' => self::INTERNAL_TOKEN]);

        for ($i = 0; $i < 10; $i++) {
            $this->sendOtp($this->phone($i), $this->proxied('203.0.113.'.($i + 1), 'wrong-token'));
        }

        $this->sendOtp($this->phone(99), $this->proxied('203.0.113.99', 'wrong-token'))->assertStatus(429);
    }

    public function test_invalid_forwarded_client_ip_falls_back_to_the_connection_ip(): void
    {
        config(['services.internal_api.token' => self::INTERNAL_TOKEN]);

        for ($i = 0; $i < 10; $i++) {
            $this->sendOtp($this->phone($i), $this->proxied('not-an-ip-'.$i));
        }

        $this->sendOtp($this->phone(99), $this->proxied('not-an-ip-9'))->assertStatus(429);
    }
}
