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
            $table->longText('maps_url')->nullable()->change();
        });
        Schema::table('suppliers', function (Blueprint $table) {
            $table->longText('maps_url')->nullable()->change();
        });
        Schema::table('billing_address', function (Blueprint $table) {
            $table->longText('maps_url')->nullable()->change();
        });
        Schema::table('project', function (Blueprint $table) {
            $table->longText('maps_url')->nullable()->change();
        });
        Schema::table('warehouse', function (Blueprint $table) {
            $table->longText('maps_url')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('maps_url')->nullable()->change();
        });
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('maps_url')->nullable()->change();
        });
        Schema::table('billing_address', function (Blueprint $table) {
            $table->string('maps_url')->nullable()->change();
        });
        Schema::table('project', function (Blueprint $table) {
            $table->string('maps_url')->nullable()->change();
        });
        Schema::table('warehouse', function (Blueprint $table) {
            $table->string('maps_url')->nullable()->change();
        });
    }
};
