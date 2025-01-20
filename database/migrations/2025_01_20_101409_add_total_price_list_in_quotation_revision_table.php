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
            $table->string('total_price_list')->nullable()->default('0')->after('revision');
            $table->string('total_price_list_after_discount')->nullable()->default('0')->after('total_price_list');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation_revision', function (Blueprint $table) {
            $table->dropColumn('total_price_list');
            $table->dropColumn('total_price_list_after_discount');
        });
    }
};
