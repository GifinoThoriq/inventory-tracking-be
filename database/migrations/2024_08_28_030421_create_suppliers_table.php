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
        Schema::create('suppliers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('supplier_pid')->unique();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('nib')->nullable();
            $table->string('phone')->nullable();
            $table->string('wa_phone')->nullable();
            $table->enum('type', ['person', 'company']);
            $table->longText('address');
            $table->string('city');
            $table->string('province');
            $table->string('country');
            $table->string('postal_code');
            $table->string('website')->nullable();
            $table->string('maps_url')->nullable();
            $table->boolean('status');
            $table->integer('supplier_source_id');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
