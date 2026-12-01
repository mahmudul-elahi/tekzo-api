<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Address\CustomerAddress;
use App\Models\Contact\Contact;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerAddressTypeTest extends TestCase
{
    private const string URL = '/api/v1/customer/addresses';

    private int $districtId;

    private int $areaId;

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
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('new_districts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('new_district_id')->nullable();
            $table->double('shipping_charge')->nullable();
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('new_district_id')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->string('recipient_name', 150)->nullable();
            $table->string('recipient_phone', 20)->nullable();
            $table->string('street')->nullable();
            $table->string('type')->default('other');
            $table->string('label')->nullable();
            $table->boolean('is_default_shipping')->default(false);
            $table->boolean('is_default_billing')->default(false);
            $table->timestamps();
        });

        Schema::create('customizations', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->string('name')->nullable();
            $table->text('value')->nullable();
        });

        $this->districtId = DB::table('new_districts')->insertGetId(['name' => 'Dhaka']);
        $this->areaId = DB::table('areas')->insertGetId(['name' => 'Dhanmondi', 'new_district_id' => $this->districtId]);

        $this->customer = Contact::query()->create(['name' => 'Rahim', 'email' => 'rahim@example.com', 'password' => 'secret-password']);
        Sanctum::actingAs($this->customer, ['*'], 'sanctum');
        Sanctum::actingAs($this->customer, ['*'], 'customer');
    }

    public function test_a_home_address_is_saved_with_the_home_label(): void
    {
        $this->postJson(self::URL, $this->address(['type' => 'home', 'label' => 'Ignored']))->assertOk();

        $this->assertDatabaseHas('customer_addresses', ['contact_id' => $this->customer->id, 'type' => 'home', 'label' => 'Home']);
    }

    public function test_returns_422_for_a_second_home_address(): void
    {
        $this->createAddress(['type' => 'home', 'label' => 'Home']);

        $this->postJson(self::URL, $this->address(['type' => 'home']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type' => 'Your Home address is already saved. Edit that one instead.']);

        $this->assertSame(1, CustomerAddress::query()->count());
    }

    public function test_another_customers_office_address_does_not_block_this_customers_office_address(): void
    {
        $otherCustomer = Contact::query()->create(['name' => 'Karim', 'email' => 'karim@example.com']);
        $this->createAddress(['contact_id' => $otherCustomer->id, 'type' => 'office', 'label' => 'Office']);

        $this->postJson(self::URL, $this->address(['type' => 'office']))->assertOk();

        $this->assertDatabaseHas('customer_addresses', ['contact_id' => $this->customer->id, 'type' => 'office']);
    }

    public function test_the_home_address_can_be_edited_and_stays_home(): void
    {
        $home = $this->createAddress(['type' => 'home', 'label' => 'Home']);

        $this->putJson(self::URL."/{$home->id}", $this->address(['type' => 'home', 'street' => 'House 40, Road 2']))->assertOk();

        $this->assertSame('House 40, Road 2', $home->fresh()->street);
    }

    public function test_returns_422_when_an_other_address_becomes_a_second_office_address(): void
    {
        $this->createAddress(['type' => 'office', 'label' => 'Office']);
        $other = $this->createAddress(['type' => 'other', 'label' => 'Gym']);

        $this->putJson(self::URL."/{$other->id}", $this->address(['type' => 'office']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type' => 'Your Office address is already saved. Edit that one instead.']);
    }

    public function test_any_number_of_other_addresses_are_saved_with_the_customers_own_labels(): void
    {
        $this->postJson(self::URL, $this->address(['type' => 'other', 'label' => "Mom's house"]))->assertOk();
        $this->postJson(self::URL, $this->address(['type' => 'other', 'label' => 'Gym']))->assertOk();

        $this->assertSame(["Mom's house", 'Gym'], CustomerAddress::query()->where('type', 'other')->orderBy('id')->pluck('label')->all());
    }

    public function test_returns_422_for_an_other_address_without_a_label(): void
    {
        $this->postJson(self::URL, $this->address(['type' => 'other']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['label' => 'Give this address a name, such as "Mom\'s house"']);
    }

    public function test_an_older_client_sending_only_the_label_home_creates_a_home_address(): void
    {
        $this->postJson(self::URL, $this->address(['label' => 'home']))->assertOk();

        $this->assertDatabaseHas('customer_addresses', ['type' => 'home', 'label' => 'Home']);
    }

    public function test_the_list_shows_home_then_office_then_other_addresses_newest_first(): void
    {
        $olderOther = $this->createAddress(['type' => 'other', 'label' => 'Gym']);
        $office = $this->createAddress(['type' => 'office', 'label' => 'Office']);
        $newerOther = $this->createAddress(['type' => 'other', 'label' => "Mom's house"]);
        $home = $this->createAddress(['type' => 'home', 'label' => 'Home']);

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.*.id', [$home->id, $office->id, $newerOther->id, $olderOther->id])
            ->assertJsonPath('data.0.type', 'home');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createAddress(array $attributes): CustomerAddress
    {
        return CustomerAddress::query()->create([
            'contact_id' => $this->customer->id,
            'new_district_id' => $this->districtId,
            'area_id' => $this->areaId,
            'street' => 'House 12, Road 5',
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function address(array $overrides = []): array
    {
        return [
            'new_district_id' => $this->districtId,
            'area_id' => $this->areaId,
            'street' => 'House 12, Road 5',
            ...$overrides,
        ];
    }
}
