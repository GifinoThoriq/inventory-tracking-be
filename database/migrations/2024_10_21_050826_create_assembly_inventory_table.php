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
        Schema::create('assembly_inventory', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('no_ref');
            $table->date('date');
            $table->string('description');
            $table->string('qty');
            $table->string('total_price_per_assembly');
            $table->string('total_price');
            $table->string('total_inventory_price');
            $table->string('total_inventory_price_per_assembly');
            $table->string('total_additional_items_price');
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('assembly_inventory');
    }
};
