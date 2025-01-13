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
            $table->string('gross_margin')->nullable()->default('0')->after('total_price_after_discount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation_revision', function (Blueprint $table) {
            $table->dropColumn('gross_margin');
        });
    }
};
