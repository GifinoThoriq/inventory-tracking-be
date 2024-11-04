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
            $table->string('code');
            $table->longText('description');
            $table->integer('unit_id');
            $table->integer('unit_report_id')->nullable();
            $table->integer('supplier_product_id');
            $table->integer('sub_category_id');
            $table->integer('manufacture_id');
            $table->string('alias');
            $table->string('price_list');
            $table->string('tax');
            $table->enum('inventory_source', ['local', 'import'])->default('local');
            $table->string('hs_code')->nullable();
            $table->string('attachment_path');
            $table->boolean('status');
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
