<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Slider\Slider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SliderListTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->nullable();
            $table->timestamps();
        });
        Schema::create('sliders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->string('heading')->nullable();
            $table->string('url')->nullable();
            $table->string('image')->nullable();
            $table->string('mobile_image')->nullable();
            $table->string('banner_feature')->nullable();
            $table->integer('numbering')->nullable();
            $table->string('status')->default('1');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('tenants')->insert(['id' => 1, 'slug' => config('services.tenant_slug')]);
    }

    public function test_every_slider_and_banner_comes_with_its_picture_for_phones(): void
    {
        $this->slider(['status' => '1', 'mobile_image' => 'https://example.test/hero-phone.webp']);
        $this->slider(['status' => '11', 'mobile_image' => 'https://example.test/banner-phone.webp']);
        $this->slider(['status' => '11', 'banner_feature' => 'home_large_banner', 'mobile_image' => 'https://example.test/large-phone.webp']);
        $this->slider(['status' => '11', 'banner_feature' => 'three_card', 'mobile_image' => 'https://example.test/three-phone.webp']);

        $this->getJson('/api/v1/sliders')
            ->assertOk()
            ->assertJsonPath('data.sliders.0.mobile_image', 'https://example.test/hero-phone.webp')
            ->assertJsonPath('data.banners.0.mobile_image', 'https://example.test/banner-phone.webp')
            ->assertJsonPath('data.homePageLargeBanner.mobile_image', 'https://example.test/large-phone.webp')
            ->assertJsonPath('data.threeCardBanners.0.mobile_image', 'https://example.test/three-phone.webp');
    }

    public function test_a_slider_without_a_picture_for_phones_says_so_with_null(): void
    {
        $this->slider(['status' => '1']);

        $slider = $this->getJson('/api/v1/sliders')->assertOk()->json('data.sliders.0');

        $this->assertSame('https://example.test/desktop.webp', $slider['image']);
        $this->assertArrayHasKey('mobile_image', $slider);
        $this->assertNull($slider['mobile_image']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function slider(array $attributes): void
    {
        Slider::query()->forceCreate(['tenant_id' => 1, 'image' => 'https://example.test/desktop.webp', ...$attributes]);
    }
}
