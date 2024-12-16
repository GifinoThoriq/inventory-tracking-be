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
        Schema::create('inventory_installation', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('inventory_id');
            $table->string('unit_inch_qty')->nullable();
            $table->string('price');
            $table->enum('price_type', ['percent', 'price'])->default('price');
            $table->string('price_per_unit');
            $table->string('price_factor');
            $table->string('selling_price');
            $table->string('gross_margin');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_installation');
    }
};
