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
        Schema::create('customers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('customer_pid')->unique();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('nik')->unique()->nullable();
            $table->string('phone')->nullable();
            $table->string('website')->nullable();
            $table->enum('type', ['person', 'company']);
            $table->longText('address');
            $table->string('maps_url')->nullable();
            $table->boolean('status');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
