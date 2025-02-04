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
            $table->string('tax')->nullable()->default('0')->after('total_installation_price_after_discount');
            $table->string('tax_price')->nullable()->default('0')->after('tax');
            $table->string('total_price_after_tax')->nullable()->default('0')->after('tax_price');
            $table->string('preliminaries')->nullable()->default('0')->after('total_price_after_tax');
            $table->string('supervision')->nullable()->default('0')->after('preliminaries');
            $table->string('test_commisioning')->nullable()->default('0')->after('supervision');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation_revision', function (Blueprint $table) {
            $table->dropColumn('tax');
            $table->dropColumn('tax_price');
            $table->dropColumn('total_price_after_tax');
            $table->dropColumn('preliminaries');
            $table->dropColumn('supervision');
            $table->dropColumn('test_commisioning');
        });
    }
};
