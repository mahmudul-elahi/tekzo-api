<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tables behind the used phone pages.
 */
trait CreatesPreOwnedSchema
{
    private function createPreOwnedSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->string('headline')->nullable();
            $table->string('slug');
            $table->text('short_description')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->boolean('is_ecommerce');
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pre_owneds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->double('price')->default(0);
            $table->string('discount_type')->nullable();
            $table->double('discount_amount')->nullable();
            $table->string('battery_health')->nullable();
            $table->string('official_service_warranty')->nullable();
            $table->boolean('is_sold')->default(false);
            $table->string('thumbnail_image')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (['brands', 'categories'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug');
                $table->string('primary_logo')->nullable();
                $table->string('shop_banner')->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->softDeletes();
            });
        }

        foreach (['pre_owned_attributes', 'pre_owned_images'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('pre_owned_id');
                $table->softDeletes();
            });
        }

        Schema::create('pre_owned_product_seos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('title')->nullable();
            $table->string('description')->nullable();
            $table->string('tags')->nullable();
            $table->text('long_description')->nullable();
        });

        Schema::create('product_specifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->softDeletes();
        });
    }
}
