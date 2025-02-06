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
        Schema::table('quotation_revision', function (Blueprint $table) {
            $table->string('grand_total_cost')->nullable()->default('0')->after('total_price_after_tax');
            $table->string('grand_total_selling_price')->nullable()->default('0')->after('grand_total_cost');
            $table->string('grand_total_gross_margin')->nullable()->default('0')->after('grand_total_selling_price');
            $table->string('preliminaries_cost')->nullable()->default('0');
            $table->string('preliminaries_price_factor')->nullable()->default('0');
            $table->string('preliminaries_gross_margin')->nullable()->default('0');
            $table->string('supervision_cost')->nullable()->default('0');
            $table->string('supervision_price_factor')->nullable()->default('0');
            $table->string('supervision_gross_margin')->nullable()->default('0');
            $table->string('test_commisioning_cost')->nullable()->default('0');
            $table->string('test_commisioning_price_factor')->nullable()->default('0');
            $table->string('test_commisioning_gross_margin')->nullable()->default('0');
            $table->string('total_installation_addon_price')->nullable()->default('0');
            $table->string('total_installation_addon_price_after_discount')->nullable()->default('0');
            $table->string('total_installation_addon_gross_margin')->nullable()->default('0');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation_revision', function (Blueprint $table) {
            $table->dropColumn('grand_total_cost');
            $table->dropColumn('grand_total_selling_price');
            $table->dropColumn('grand_total_gross_margin');
            $table->dropColumn('preliminaries_cost');
            $table->dropColumn('preliminaries_price_factor');
            $table->dropColumn('preliminaries_gross_margin');
            $table->dropColumn('supervision_cost');
            $table->dropColumn('supervision_price_factor');
            $table->dropColumn('supervision_gross_margin');
            $table->dropColumn('test_commisioning_cost');
            $table->dropColumn('test_commisioning_price_factor');
            $table->dropColumn('test_commisioning_gross_margin');
            $table->dropColumn('total_installation_addon_price');
            $table->dropColumn('total_installation_addon_price_after_discount');
            $table->dropColumn('total_installation_addon_gross_margin');
        });
    }
};
