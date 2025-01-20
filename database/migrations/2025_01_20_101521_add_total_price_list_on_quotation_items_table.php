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
        Schema::table('quotation_items', function (Blueprint $table) {
            $table->string('total_price_list_per_product')->nullable()->default('0')->after('discount_installation');
            $table->string('total_price_list_per_product_after_discount')->nullable()->default('0')->after('total_price_list_per_product');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation_items', function (Blueprint $table) {
            $table->dropColumn('total_price_list_per_product');
            $table->dropColumn('total_price_list_per_product_after_discount');
        });
    }
};
