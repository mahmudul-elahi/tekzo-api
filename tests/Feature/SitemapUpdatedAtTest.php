<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The website's sitemaps read "last changed" from updated_at on these lists.
 */
class SitemapUpdatedAtTest extends TestCase
{
    private const string STORED = '2026-12-20 08:30:00';

    private const string RETURNED = '2026-12-20T08:30:00.000000Z';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->softDeletes();
        });
    }

    public function test_policies_return_when_they_last_changed(): void
    {
        Schema::create('widgets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->string('type');
            $table->timestamps();
        });
        DB::table('tenants')->insert(['id' => 1, 'slug' => config('services.tenant_slug')]);
        DB::table('widgets')->insert(['tenant_id' => 1, 'name' => 'Return Policy', 'type' => 'return-policy', 'updated_at' => self::STORED]);

        $response = $this->getJson('/api/v1/policies');

        $response->assertOk()->assertJsonPath('data.0.updated_at', self::RETURNED);
    }

    public function test_offers_return_when_they_last_changed_and_their_banner_for_phones(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug');
            $table->string('mobile_banner')->nullable();
            $table->boolean('is_active');
            $table->timestamps();
        });
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            foreach (['slug', 'title', 'description', 'tags', 'primary_logo', 'shop_banner', 'info_banner'] as $column) {
                $table->string($column)->nullable();
            }
            $table->softDeletes();
        });
        DB::table('offers')->insert(['title' => 'Winter Sale', 'slug' => 'winter-sale', 'is_active' => 1, 'mobile_banner' => 'https://example.test/phone.webp', 'updated_at' => self::STORED]);

        $response = $this->getJson('/api/v1/offers');

        $response->assertOk()
            ->assertJsonPath('data.offers.0.updated_at', self::RETURNED)
            ->assertJsonPath('data.offers.0.mobile_banner', 'https://example.test/phone.webp');
    }

    public function test_outlets_return_when_they_last_changed(): void
    {
        Schema::create('outlets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->boolean('status');
            $table->timestamps();
        });
        Schema::create('outlet_images', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('outlet_id');
            $table->string('image_url');
            $table->string('alt_text')->nullable();
            $table->integer('sort_order')->default(0);
        });
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            foreach (['slug', 'title', 'description', 'tags', 'primary_logo', 'shop_banner', 'info_banner'] as $column) {
                $table->string($column)->nullable();
            }
            $table->softDeletes();
        });
        DB::table('outlets')->insert(['name' => 'Bashundhara', 'slug' => 'bashundhara', 'status' => 1, 'updated_at' => self::STORED]);

        $response = $this->getJson('/api/v1/outlets');

        $response->assertOk()->assertJsonPath('data.outlets.0.updated_at', self::RETURNED);
    }
}
