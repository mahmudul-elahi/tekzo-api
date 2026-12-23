<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Contact\Contact;
use App\Models\Customer\CustomerRefreshToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsRefreshTokenSchema;
use Tests\TestCase;

class RefreshTokenTest extends TestCase
{
    use BuildsRefreshTokenSchema;

    private const string PASSWORD = 'secret-password';

    private Contact $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->string('type')->default('consumer');
            $table->string('status')->default('active');
            $table->boolean('online')->default(false);
            $table->timestamp('last_login_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('verification_codes', function (Blueprint $table) {
            $table->id();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('code');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        $this->buildRefreshTokenSchema();

        $this->customer = Contact::query()->create([
            'name' => 'Rahim',
            'email' => 'rahim@example.com',
            'phone' => '+8801712345678',
            'password' => Hash::make(self::PASSWORD),
        ]);
    }

    public function test_login_returns_a_refresh_token_and_the_access_tokens_lifetime(): void
    {
        config(['sanctum.expiration' => 60]);

        $tokens = $this->login();

        $this->assertSame(64, strlen($tokens['refresh_token']));
        $this->assertSame(3600, $tokens['expires_in']);
        $this->assertDatabaseMissing('customer_refresh_tokens', ['token_hash' => $tokens['refresh_token']]);
    }

    public function test_a_refresh_token_gives_a_working_access_token_after_the_old_one_expired(): void
    {
        config(['sanctum.expiration' => 60]);
        $tokens = $this->login();
        $this->travel(2)->hours();
        $this->withToken($tokens['access_token'])->postJson('/api/v1/customer/logout')->assertUnauthorized();

        $renewed = $this->refresh($tokens['refresh_token'])->assertOk()->json('data');

        $this->assertSame('Bearer', $renewed['token_type']);
        $this->assertNotSame($tokens['refresh_token'], $renewed['refresh_token']);
        $this->assertStillSignedIn($renewed['access_token']);
    }

    public function test_two_tabs_can_renew_with_the_same_token_at_the_same_moment(): void
    {
        $tokens = $this->login();

        $first = $this->refresh($tokens['refresh_token'])->assertOk()->json('data');
        $this->travel(20)->seconds();
        $second = $this->refresh($tokens['refresh_token'])->assertOk()->json('data');

        $this->refresh($first['refresh_token'])->assertOk();
        $this->refresh($second['refresh_token'])->assertOk();
    }

    public function test_using_an_old_refresh_token_again_ends_that_sign_in_only(): void
    {
        $otherDevice = $this->login();
        $tokens = $this->login();
        $renewed = $this->refresh($tokens['refresh_token'])->assertOk()->json('data');
        $this->travel(31)->seconds();

        $this->refresh($tokens['refresh_token'])->assertUnauthorized();

        $this->refresh($renewed['refresh_token'])->assertUnauthorized();
        $this->assertSignedOut($renewed['access_token']);
        $this->refresh($otherDevice['refresh_token'])->assertOk();
    }

    public function test_an_expired_refresh_token_is_refused(): void
    {
        $tokens = $this->login();
        $this->travel(91)->days();

        $this->refresh($tokens['refresh_token'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Your session has ended. Please log in again.');
    }

    public function test_an_unknown_refresh_token_is_refused(): void
    {
        $this->refresh('not-a-token')->assertUnauthorized();
    }

    public function test_returns_422_without_a_refresh_token(): void
    {
        $this->postJson(route('auth.refresh'))->assertUnprocessable()->assertJsonValidationErrors('refresh_token');
    }

    public function test_a_deleted_customer_cannot_renew(): void
    {
        $tokens = $this->login();
        $this->customer->delete();

        $this->refresh($tokens['refresh_token'])->assertUnauthorized();
    }

    public function test_logout_ends_this_sign_in_and_keeps_the_other_devices(): void
    {
        $otherDevice = $this->login();
        $tokens = $this->login();

        $this->authorized($tokens['access_token'])->postJson('/api/v1/customer/logout')->assertOk();

        $this->assertSignedOut($tokens['access_token']);
        $this->refresh($tokens['refresh_token'])->assertUnauthorized();
        $this->refresh($otherDevice['refresh_token'])->assertOk();
    }

    public function test_changing_the_password_ends_every_other_sign_in(): void
    {
        $otherDevice = $this->login();
        $tokens = $this->login();

        $this->authorized($tokens['access_token'])->postJson('/api/v1/customer/change-password', [
            'current_password' => self::PASSWORD,
            'password' => 'another-password',
            'password_confirmation' => 'another-password',
        ])->assertOk();

        $this->refresh($otherDevice['refresh_token'])->assertUnauthorized();
        $this->assertSignedOut($otherDevice['access_token']);
        $this->refresh($tokens['refresh_token'])->assertOk();
    }

    public function test_resetting_the_password_ends_every_sign_in(): void
    {
        $tokens = $this->login();
        DB::table('verification_codes')->insert([
            'email' => 'rahim@example.com',
            'code' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(5),
        ]);

        $this->postJson(route('auth.forgot.confirm-password'), [
            'email' => 'rahim@example.com',
            'otp' => '123456',
            'password' => 'another-password',
            'password_confirmation' => 'another-password',
        ])->assertOk();

        $this->refresh($tokens['refresh_token'])->assertUnauthorized();
        $this->assertSignedOut($tokens['access_token']);
    }

    public function test_only_expired_refresh_tokens_are_pruned(): void
    {
        $this->login();
        $this->travel(91)->days();
        $this->login();

        $this->artisan('model:prune', ['--model' => [CustomerRefreshToken::class]])->assertSuccessful();

        $this->assertTrue(CustomerRefreshToken::query()->sole()->expires_at->isFuture());
    }

    /**
     * @return array{access_token: string, refresh_token: string, expires_in: int, token_type: string}
     */
    private function login(): array
    {
        return $this->postJson(route('auth.login'), ['login' => 'rahim@example.com', 'password' => self::PASSWORD])
            ->assertOk()
            ->json('data');
    }

    private function refresh(string $refreshToken): TestResponse
    {
        return $this->postJson(route('auth.refresh'), ['refresh_token' => $refreshToken]);
    }

    /**
     * Guards keep the customer of the previous request, which a real request never sees.
     */
    private function authorized(string $accessToken): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($accessToken);
    }

    private function assertStillSignedIn(string $accessToken): void
    {
        $this->authorized($accessToken)->postJson('/api/v1/customer/logout')->assertOk();
    }

    private function assertSignedOut(string $accessToken): void
    {
        $this->authorized($accessToken)->postJson('/api/v1/customer/logout')->assertUnauthorized();
    }
}
