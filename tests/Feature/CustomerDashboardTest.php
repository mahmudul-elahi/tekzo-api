<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\StatusEnum;
use App\Models\Contact\Contact;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('secondary_phone')->nullable();
            $table->string('address')->nullable();
            $table->string('password')->nullable();
            $table->string('gender')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('profile_picture')->nullable();
            $table->unsignedBigInteger('total_points')->default(0);
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->unsignedBigInteger('elite_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('contact_elite_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id');
            $table->unsignedBigInteger('elite_id');
            $table->timestamp('achieved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id');
            $table->string('invoice_number')->nullable();
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->decimal('due_amount', 12, 2)->default(0);
            $table->unsignedTinyInteger('status')->default(2);
            $table->string('payment_method')->default('cod');
            $table->unsignedTinyInteger('payment_status')->nullable();
            $table->timestamps();
        });

        Schema::create('order_confirmations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('invoice_no')->nullable();
            $table->string('track_url')->nullable();
            $table->string('delivery_note')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('wishlists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id');
            $table->timestamps();
        });

        Schema::create('wishlist_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wishlist_id');
            $table->timestamps();
        });

        Schema::create('elites', function (Blueprint $table) {
            $table->id();
            $table->string('status_name');
            $table->unsignedInteger('point');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->string('product_image')->nullable();
            $table->unsignedInteger('warranty_day')->nullable();
            $table->boolean('is_ecommerce')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id');
            $table->date('date');
            $table->string('full_invoice_number')->nullable();
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->string('serial_number')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id');
            $table->date('date');
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->string('serial_number')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('courier_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->string('provider');
            $table->string('consignment_id')->nullable();
            $table->string('tracking_code')->nullable();
            $table->string('status')->nullable();
            $table->json('raw_response')->nullable();
            $table->timestamps();
        });

        Schema::create('warranty_claims', function (Blueprint $table) {
            $table->id();
            $table->string('serial_number');
            $table->unsignedTinyInteger('status');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id');
            $table->timestamps();
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id');
            $table->unsignedBigInteger('new_district_id')->nullable();
            $table->unsignedBigInteger('area_id')->nullable();
            $table->boolean('is_default_shipping')->default(false);
            $table->boolean('is_default_billing')->default(false);
            $table->timestamps();
        });
    }

    public function test_the_dashboard_returns_the_customers_overview(): void
    {
        $customer = Contact::query()->create([
            'name' => 'Rahim',
            'email' => 'rahim@example.com',
            'phone' => '+8801712345678',
            'password' => 'secret-password',
            'phone_verified_at' => now(),
        ]);
        $someoneElse = Contact::query()->create(['name' => 'Karim', 'password' => 'secret-password']);
        DB::table('carts')->insert([['contact_id' => $customer->id], ['contact_id' => $someoneElse->id]]);

        Sanctum::actingAs($customer, ['*'], 'sanctum');
        Sanctum::actingAs($customer, ['*'], 'customer');

        $this->getJson(route('customer.dashboard'))
            ->assertOk()
            ->assertJsonPath('data.profile.name', 'Rahim')
            ->assertJsonPath('data.profile.is_phone_verified', true)
            ->assertJsonPath('data.statistics.totalOrder', 0)
            ->assertJsonPath('data.statistics.totalCart', 1)
            ->assertJsonPath('data.recent_orders', [])
            ->assertJsonPath('data.default_addresses.shippingAddress', null)
            ->assertJsonPath('data.default_addresses.billingAddress', null)
            ->assertJsonPath('data.spending', ['currency' => 'BDT', 'online' => 0, 'in_store' => 0, 'total' => 0, 'amount_due' => 0])
            ->assertJsonPath('data.spending_growth', ['currency' => 'BDT', 'this_month' => 0, 'last_month' => 0, 'change_percent' => null])
            ->assertJsonCount(12, 'data.monthly_spending')
            ->assertJsonPath('data.devices', ['count' => 0, 'items' => []])
            ->assertJsonPath('data.active_orders', []);
    }

    public function test_spending_counts_delivered_orders_and_shop_purchases_less_returns(): void
    {
        $customer = $this->signIn();
        $someoneElse = Contact::query()->create(['name' => 'Karim', 'password' => 'secret-password']);
        DB::table('orders')->insert([
            ['contact_id' => $customer->id, 'grand_total' => 1000, 'due_amount' => 0, 'status' => StatusEnum::Complete->value],
            ['contact_id' => $customer->id, 'grand_total' => 400, 'due_amount' => 400, 'status' => StatusEnum::Pending->value],
            ['contact_id' => $customer->id, 'grand_total' => 700, 'due_amount' => 700, 'status' => StatusEnum::Rejected->value],
            ['contact_id' => $someoneElse->id, 'grand_total' => 9000, 'due_amount' => 9000, 'status' => StatusEnum::Complete->value],
        ]);
        DB::table('sales')->insert([
            ['contact_id' => $customer->id, 'date' => '2026-10-01', 'grand_total' => 2500],
            ['contact_id' => $someoneElse->id, 'date' => '2026-10-01', 'grand_total' => 8000],
        ]);
        DB::table('sale_returns')->insert(['contact_id' => $customer->id, 'date' => '2026-10-05', 'grand_total' => 500]);

        $response = $this->getJson(route('customer.dashboard'));

        $response->assertOk()
            ->assertJsonPath('data.spending', ['currency' => 'BDT', 'online' => 1000, 'in_store' => 2000, 'total' => 3000, 'amount_due' => 400]);
    }

    public function test_monthly_spending_covers_the_last_twelve_months(): void
    {
        $this->travelTo('2026-11-15 10:00:00');
        $customer = $this->signIn();
        DB::table('orders')->insert([
            ['contact_id' => $customer->id, 'grand_total' => 1200, 'status' => StatusEnum::Complete->value, 'created_at' => '2026-11-02 09:00:00'],
            ['contact_id' => $customer->id, 'grand_total' => 999, 'status' => StatusEnum::Complete->value, 'created_at' => '2025-11-30 09:00:00'],
        ]);
        DB::table('sales')->insert(['contact_id' => $customer->id, 'date' => '2026-03-10', 'grand_total' => 3000]);
        DB::table('sale_returns')->insert(['contact_id' => $customer->id, 'date' => '2026-03-20', 'grand_total' => 1000]);

        $response = $this->getJson(route('customer.dashboard'));

        $response->assertOk()
            ->assertJsonCount(12, 'data.monthly_spending')
            ->assertJsonPath('data.monthly_spending.0', ['month' => '2025-12', 'online' => 0, 'in_store' => 0])
            ->assertJsonPath('data.monthly_spending.3', ['month' => '2026-03', 'online' => 0, 'in_store' => 2000])
            ->assertJsonPath('data.monthly_spending.11', ['month' => '2026-11', 'online' => 1200, 'in_store' => 0]);
    }

    public function test_spending_growth_compares_this_month_with_last_month(): void
    {
        $this->travelTo('2026-11-15 10:00:00');
        $customer = $this->signIn();
        DB::table('orders')->insert([
            ['contact_id' => $customer->id, 'grand_total' => 1000, 'status' => StatusEnum::Complete->value, 'created_at' => '2026-10-10 09:00:00'],
            ['contact_id' => $customer->id, 'grand_total' => 500, 'status' => StatusEnum::Complete->value, 'created_at' => '2026-11-02 09:00:00'],
        ]);
        DB::table('sales')->insert(['contact_id' => $customer->id, 'date' => '2026-11-05', 'grand_total' => 1000]);

        $response = $this->getJson(route('customer.dashboard'));

        $response->assertOk()
            ->assertJsonPath('data.spending_growth', ['currency' => 'BDT', 'this_month' => 1500, 'last_month' => 1000, 'change_percent' => 50]);
    }

    public function test_elite_progress_shows_the_points_needed_for_the_next_tier(): void
    {
        $bronze = DB::table('elites')->insertGetId(['status_name' => 'Bronze', 'point' => 8000]);
        $silver = DB::table('elites')->insertGetId(['status_name' => 'Silver', 'point' => 15000]);
        $customer = $this->signIn(['total_points' => 10000, 'elite_id' => $bronze]);

        $response = $this->getJson(route('customer.dashboard'));

        $response->assertOk()
            ->assertJsonPath('data.elite_progress', [
                'points' => 10000,
                'current' => ['id' => $bronze, 'status_name' => 'Bronze', 'point' => 8000],
                'next' => ['id' => $silver, 'status_name' => 'Silver', 'point' => 15000],
                'points_to_next' => 5000,
                'progress_percent' => 28,
            ]);
    }

    public function test_elite_progress_is_complete_at_the_top_tier(): void
    {
        $platinum = DB::table('elites')->insertGetId(['status_name' => 'Platinum', 'point' => 50000]);
        $this->signIn(['total_points' => 60000, 'elite_id' => $platinum]);

        $response = $this->getJson(route('customer.dashboard'));

        $response->assertOk()
            ->assertJsonPath('data.elite_progress.next', null)
            ->assertJsonPath('data.elite_progress.points_to_next', 0)
            ->assertJsonPath('data.elite_progress.progress_percent', 100);
    }

    public function test_devices_list_owned_serial_numbered_purchases_with_their_warranty(): void
    {
        $this->travelTo('2026-11-15 10:00:00');
        $customer = $this->signIn();
        $someoneElse = Contact::query()->create(['name' => 'Karim', 'password' => 'secret-password']);
        $phone = DB::table('products')->insertGetId(['product_name' => 'Pixel 9', 'warranty_day' => 365, 'is_ecommerce' => false]);
        $earbuds = DB::table('products')->insertGetId(['product_name' => 'Buds', 'warranty_day' => 30]);
        $cable = DB::table('products')->insertGetId(['product_name' => 'Cable']);
        $sale = DB::table('sales')->insertGetId(['contact_id' => $customer->id, 'date' => '2026-06-01', 'full_invoice_number' => 'INV-1']);
        $otherSale = DB::table('sales')->insertGetId(['contact_id' => $someoneElse->id, 'date' => '2026-06-01']);
        DB::table('sale_items')->insert([
            ['sale_id' => $sale, 'product_id' => $phone, 'serial_number' => 'IMEI-PHONE'],
            ['sale_id' => $sale, 'product_id' => $earbuds, 'serial_number' => 'SN-BUDS'],
            ['sale_id' => $sale, 'product_id' => $earbuds, 'serial_number' => 'SN-RETURNED'],
            ['sale_id' => $sale, 'product_id' => $cable, 'serial_number' => null],
            ['sale_id' => $otherSale, 'product_id' => $phone, 'serial_number' => 'IMEI-OTHER'],
        ]);
        DB::table('sale_return_items')->insert(['sale_id' => $sale, 'serial_number' => 'SN-RETURNED']);
        $claim = DB::table('warranty_claims')->insertGetId([
            'serial_number' => 'IMEI-PHONE', 'status' => StatusEnum::Pending->value, 'created_at' => '2026-11-10 08:00:00',
        ]);

        $response = $this->getJson(route('customer.dashboard'));

        $response->assertOk()
            ->assertJsonPath('data.devices.count', 2)
            ->assertJsonCount(2, 'data.devices.items');
        $devices = collect($response->json('data.devices.items'))->keyBy('serial_number');
        $this->assertSame([
            'serial_number' => 'IMEI-PHONE',
            'product_name' => 'Pixel 9',
            'product_image' => null,
            'invoice_number' => 'INV-1',
            'purchased_on' => '2026-06-01',
            'warranty_ends_on' => '2027-06-01',
            'warranty_days_left' => 198,
            'is_under_warranty' => true,
            'warranty_claim' => [
                'id' => $claim,
                'status' => ['id' => 2, 'key' => 'Pending', 'label' => 'Submitted', 'color' => 'warning'],
                'submitted_at' => '2026-11-10T08:00:00+00:00',
            ],
        ], $devices['IMEI-PHONE']);
        $this->assertNull($devices['SN-BUDS']['warranty_claim']);
        $this->assertSame('2026-07-01', $devices['SN-BUDS']['warranty_ends_on']);
        $this->assertSame(0, $devices['SN-BUDS']['warranty_days_left']);
        $this->assertFalse($devices['SN-BUDS']['is_under_warranty']);
    }

    public function test_active_orders_show_orders_not_yet_delivered_with_their_tracking(): void
    {
        $customer = $this->signIn();
        $onTheWay = DB::table('orders')->insertGetId([
            'contact_id' => $customer->id, 'invoice_number' => 'ORD-1', 'grand_total' => 1500, 'due_amount' => 1500, 'status' => StatusEnum::OnWay->value,
        ]);
        DB::table('orders')->insert([
            ['contact_id' => $customer->id, 'invoice_number' => 'ORD-2', 'status' => StatusEnum::Hold->value],
            ['contact_id' => $customer->id, 'invoice_number' => 'ORD-3', 'status' => StatusEnum::Complete->value],
        ]);
        DB::table('order_confirmations')->insert(['order_id' => $onTheWay, 'track_url' => 'https://courier.example.com/track/1', 'delivery_note' => 'Arrives tomorrow']);

        $response = $this->getJson(route('customer.dashboard'));

        $response->assertOk()
            ->assertJsonCount(2, 'data.active_orders')
            ->assertJsonPath('data.active_orders.0.invoice_number', 'ORD-2')
            ->assertJsonPath('data.active_orders.0.status.label', 'On hold')
            ->assertJsonPath('data.active_orders.1.invoice_number', 'ORD-1')
            ->assertJsonPath('data.active_orders.1.status', [
                'id' => 6, 'key' => 'OnWay', 'label' => 'On the way', 'color' => 'info', 'group' => 'active', 'is_final' => false, 'step' => 5,
            ])
            ->assertJsonPath('data.active_orders.1.currency', 'BDT')
            ->assertJsonPath('data.active_orders.1.due_amount', 1500)
            ->assertJsonPath('data.active_orders.1.tracking.tracking_url', 'https://courier.example.com/track/1')
            ->assertJsonPath('data.active_orders.1.tracking.delivery_note', 'Arrives tomorrow')
            ->assertJsonPath('data.active_orders.1.tracking.steps', []);
    }

    public function test_orders_with_statuses_set_by_the_pos_are_shown(): void
    {
        $customer = $this->signIn();
        DB::table('orders')->insert([
            ['contact_id' => $customer->id, 'status' => StatusEnum::Confirmed->value, 'created_at' => '2026-11-02 09:00:00'],
            ['contact_id' => $customer->id, 'status' => StatusEnum::Hold->value, 'created_at' => '2026-11-01 09:00:00'],
        ]);

        $response = $this->getJson(route('customer.dashboard'));

        $response->assertOk()
            ->assertJsonPath('data.recent_orders.0.status.name', 'Confirmed')
            ->assertJsonPath('data.recent_orders.1.status.name', 'Hold');
    }

    public function test_the_wishlist_count_counts_saved_products(): void
    {
        $customer = $this->signIn();
        $someoneElse = Contact::query()->create(['name' => 'Karim', 'password' => 'secret-password']);
        $wishlist = DB::table('wishlists')->insertGetId(['contact_id' => $customer->id]);
        $otherWishlist = DB::table('wishlists')->insertGetId(['contact_id' => $someoneElse->id]);
        DB::table('wishlist_items')->insert([['wishlist_id' => $wishlist], ['wishlist_id' => $wishlist], ['wishlist_id' => $otherWishlist]]);

        $response = $this->getJson(route('customer.dashboard'));

        $response->assertOk()->assertJsonPath('data.statistics.totalWishlist', 2);
    }

    public function test_a_guest_cannot_see_a_dashboard(): void
    {
        $this->getJson(route('customer.dashboard'))->assertUnauthorized();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function signIn(array $attributes = []): Contact
    {
        $customer = Contact::query()->create(['name' => 'Rahim', 'password' => 'secret-password', ...$attributes]);
        Sanctum::actingAs($customer, ['*'], 'sanctum');
        Sanctum::actingAs($customer, ['*'], 'customer');

        return $customer;
    }
}
