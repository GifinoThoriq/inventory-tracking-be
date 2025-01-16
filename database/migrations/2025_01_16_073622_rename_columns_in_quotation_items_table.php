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
            $table->renameColumn('installation_price', 'unit_installation_price_after_discount');
            $table->renameColumn('installation_price_after_discount', 'total_installation_price_after_discount');
            $table->string('installation_gross_margin')->nullable()->default('0');
            $table->string('total_installation_price')->nullable()->default('0');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation_items', function (Blueprint $table) {
            $table->renameColumn('unit_installation_price_after_discount', 'installation_price');
            $table->renameColumn('total_installation_price_after_discount', 'installation_price_after_discount');
            $table->dropColumn('installation_gross_margin');
            $table->dropColumn('total_installation_price');
        });
    }
};
