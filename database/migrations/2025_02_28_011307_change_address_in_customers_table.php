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
        Schema::table('customers', function (Blueprint $table) {
            $table->longText('address')->nullable()->change();
            $table->longText('address_line_2')->nullable()->after('address');
            $table->longText('address_line_3')->nullable()->after('address_line_2');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('address_line_2');
            $table->dropColumn('address_line_3');
            $table->longText('address')->nullable(false)->change();
        });
    }
};
