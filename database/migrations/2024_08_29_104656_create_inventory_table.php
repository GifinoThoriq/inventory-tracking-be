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
        Schema::create('inventory', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('code');
            $table->longText('description');
            $table->integer('unit_id');
            $table->integer('supplier_product_id');
            $table->string('supplier_id');
            $table->string('price_list');
            $table->string('discount');
            $table->string('discount_price');
            $table->string('tax');
            $table->enum('discount_type', ['percent', 'price'])->default('percent');
            $table->string('product_cost');
            $table->string('price_factor');
            $table->string('selling_price');
            $table->boolean('status');
            $table->string('qty');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory');
    }
};
