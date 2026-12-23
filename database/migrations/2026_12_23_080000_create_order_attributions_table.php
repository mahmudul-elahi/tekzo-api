<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the website knew about the visit an order came from: ad click and browser IDs, and
 * whether the customer allowed tracking.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('order_attributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->string('fbp')->nullable();
            $table->text('fbc')->nullable();
            $table->string('ttp')->nullable();
            $table->text('ttclid')->nullable();
            $table->text('gclid')->nullable();
            $table->string('ga_client_id')->nullable();
            $table->string('ga_session_id')->nullable();
            $table->text('source_url')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->boolean('consent')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_attributions');
    }
};
