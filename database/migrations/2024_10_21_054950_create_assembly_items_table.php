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
        Schema::create('assembly_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('assembly_id');
            $table->string('inventory_id');
            $table->string('qty');
            $table->string('total_qty');
            $table->enum('type', ['inventory', 'assembly'])->default('inventory');
            $table->string('each_product_cost');
            $table->string('total_product_cost');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('assembly_items');
    }
};
