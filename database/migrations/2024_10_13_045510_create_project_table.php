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
            $table->date('issue_date');
            $table->string('customer_id');
            $table->enum('project_category', ['cat_awarded', 'cat_a_plus', 'cat_a', 'cat_b', 'cat_c', 'cat_d', 'cat_f'])->default('cat_awarded');
            $table->enum('remarks', ['siphonic_system', 'fastflow'])->default('siphonic_system');
            $table->longText('address');
            $table->string('city');
            $table->string('province');
            $table->string('country');
            $table->string('postal_code');
            $table->string('maps_url');
            $table->string('segmentation_id');
            $table->string('customer_firm_id');
            $table->string('competitor');
            $table->string('year');
            $table->string('month');
            $table->string('reason_failed')->nullable();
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
