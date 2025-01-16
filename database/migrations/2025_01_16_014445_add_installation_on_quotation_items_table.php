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
            $table->string('discount_installation')->nullable()->default('0')->after('discount');
            $table->string('installation_price')->nullable()->default('0')->after('total_price_per_product_after_discount');
            $table->string('installation_price_after_discount')->nullable()->default('0')->after('installation_price');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation_items', function (Blueprint $table) {
            $table->dropColumn('discount_installation');
            $table->dropColumn('installation_price');
            $table->dropColumn('installation_price_after_discount');
        });
    }
};
