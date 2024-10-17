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
        Schema::create('project', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('project_pid')->unique();
            $table->string('name');
            $table->longText('description');
            $table->date('order_date')->nullable();
            $table->date('delivery_date')->nullable();
            $table->string('customer_id');
            $table->string('progress')->nullable();
            $table->boolean('status')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('project');
    }
};
