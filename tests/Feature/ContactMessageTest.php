<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ContactMessageTest extends TestCase
{
    private const string URL = '/api/v1/contacts';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('contact_us', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->text('subject')->nullable();
            $table->text('message')->nullable();
            $table->string('status')->default('1');
            $table->timestamps();
            $table->softDeletes();
            $table->string('phone', 20)->nullable();
        });
    }

    #[TestWith(['01711223344'])]
    #[TestWith(['8801711223344'])]
    #[TestWith(['+8801711223344'])]
    public function test_saves_a_message_with_only_name_phone_and_message(string $phone): void
    {
        $this->postJson(self::URL, ['name' => 'Rahim', 'phone' => $phone, 'email' => '', 'message' => 'Call me back'])
            ->assertOk();

        $this->assertDatabaseHas('contact_us', [
            'name' => 'Rahim',
            'phone' => '+8801711223344',
            'email' => null,
            'subject' => null,
            'message' => 'Call me back',
        ]);
    }

    public function test_returns_422_when_name_phone_or_message_is_missing(): void
    {
        $this->postJson(self::URL, ['email' => 'rahim@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'phone', 'message'])
            ->assertJsonMissingValidationErrors(['email', 'subject']);

        $this->assertDatabaseCount('contact_us', 0);
    }

    public function test_returns_422_for_a_number_that_is_not_a_bangladeshi_mobile(): void
    {
        $this->postJson(self::URL, ['name' => 'Rahim', 'phone' => '12345', 'message' => 'Call me back'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.phone.0', 'Enter a valid Bangladeshi mobile number (01XXXXXXXXX).');
    }

    public function test_returns_422_for_an_email_that_is_not_an_address(): void
    {
        $this->postJson(self::URL, ['name' => 'Rahim', 'phone' => '01711223344', 'email' => 'abc', 'message' => 'Call me back'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'The email field must be a valid email address.']);
    }
}
