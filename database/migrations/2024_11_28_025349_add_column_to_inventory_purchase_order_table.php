<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('inventory_purchase_order', function (Blueprint $table) {
            $table->longText('address_shipping')->nullable();
            $table->string('city_shipping')->nullable();
            $table->string('province_shipping')->nullable();
            $table->string('country_shipping')->nullable();
            $table->string('postal_code_shipping')->nullable();
            $table->longText('address_billing')->nullable();
            $table->string('city_billing')->nullable();
            $table->string('province_billing')->nullable();
            $table->string('country_billing')->nullable();
            $table->string('postal_code_billing')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory_purchase_order', function (Blueprint $table) {
            $table->dropColumn([
                'address_shipping',
                'city_shipping',
                'province_shipping',
                'country_shipping',
                'postal_code_shipping',
                'address_billing',
                'city_billing',
                'province_billing',
                'country_billing',
                'postal_code_billing'
            ]);
        });
    }
};
