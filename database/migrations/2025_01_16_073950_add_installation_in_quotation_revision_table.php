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
            $table->string('installation_gross_margin')->nullable()->default('0')->after('gross_margin');
            $table->string('total_installation_price')->nullable()->default('0')->after('installation_gross_margin');
            $table->string('total_installation_price_after_discount')->nullable()->default('0')->after('total_installation_price');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation_revision', function (Blueprint $table) {
            $table->dropColumn('installation_gross_margin');
            $table->dropColumn('total_installation_price');
            $table->dropColumn('total_installation_price_after_discount');
        });
    }
};
