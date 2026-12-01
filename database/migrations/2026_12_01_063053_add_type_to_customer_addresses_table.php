<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Splits an address's kind from its name. `type` is home, office or other; a customer has at most
 * one home and one office address, which `singular_type` enforces with a unique index (it is null
 * for other addresses, and MySQL allows any number of nulls). `label` becomes free text, so an
 * other address can be called "Mom's house".
 *
 * Existing addresses keep their kind. When a customer already has several home (or office)
 * addresses, the default shipping one (or, failing that, the newest) stays home; the rest become
 * other addresses still labelled "Home".
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table) {
            $table->enum('type', ['home', 'office', 'other'])->default('other')->after('area_id');
            $table->string('label', 50)->nullable()->change();
        });

        DB::table('customer_addresses')->where('label', 'home')->update(['type' => 'home', 'label' => 'Home']);
        DB::table('customer_addresses')->where('label', 'office')->update(['type' => 'office', 'label' => 'Office']);
        DB::table('customer_addresses')->where(fn ($query) => $query->where('label', 'others')->orWhereNull('label'))
            ->update(['type' => 'other', 'label' => 'Other']);

        foreach (['home', 'office'] as $type) {
            $this->keepOneAddressPerCustomer($type);
        }

        Schema::table('customer_addresses', function (Blueprint $table) {
            $table->string('singular_type', 10)->nullable()
                ->storedAs("case when `type` in ('home', 'office') then `type` end")
                ->after('type');
            $table->unique(['contact_id', 'singular_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table) {
            $table->dropUnique(['contact_id', 'singular_type']);
            $table->dropColumn('singular_type');
        });

        DB::table('customer_addresses')->whereIn('type', ['home', 'office'])->update(['label' => DB::raw('`type`')]);
        DB::table('customer_addresses')->where('type', 'other')->update(['label' => 'others']);

        Schema::table('customer_addresses', function (Blueprint $table) {
            $table->enum('label', ['home', 'office', 'others'])->nullable()->change();
            $table->dropColumn('type');
        });
    }

    /**
     * Turn every address of this type but one per customer into an other address.
     */
    private function keepOneAddressPerCustomer(string $type): void
    {
        $contactIds = DB::table('customer_addresses')
            ->where('type', $type)
            ->groupBy('contact_id')
            ->havingRaw('count(*) > 1')
            ->pluck('contact_id');

        foreach ($contactIds as $contactId) {
            $keptId = DB::table('customer_addresses')
                ->where('contact_id', $contactId)
                ->where('type', $type)
                ->orderByDesc('is_default_shipping')
                ->orderByDesc('id')
                ->value('id');

            DB::table('customer_addresses')
                ->where('contact_id', $contactId)
                ->where('type', $type)
                ->where('id', '!=', $keptId)
                ->update(['type' => 'other']);
        }
    }
};
