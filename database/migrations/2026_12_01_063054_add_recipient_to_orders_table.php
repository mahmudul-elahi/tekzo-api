<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An order keeps its own copy of where it goes and who receives it, so editing or deleting a
 * saved address no longer changes past orders. Both recipient columns are null when the
 * customer receives the order themselves.
 *
 * Orders placed from a saved address so far only pointed at it; they get the copy now.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('recipient_name', 150)->nullable()->after('address');
            $table->string('recipient_phone', 20)->nullable()->after('recipient_name');
        });

        DB::statement(<<<'SQL'
            update orders
            inner join customer_addresses on customer_addresses.id = orders.shipping_address_id
            set orders.address = customer_addresses.street,
                orders.area_id = customer_addresses.area_id,
                orders.new_district_id = customer_addresses.new_district_id,
                orders.recipient_name = customer_addresses.recipient_name,
                orders.recipient_phone = customer_addresses.recipient_phone
            where orders.address is null or orders.address = ''
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['recipient_name', 'recipient_phone']);
        });
    }
};
