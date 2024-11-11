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
        Schema::create('project_specification', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('project_id');
            $table->enum('specification', ['siphonic_system', 'gravity_system'])->default('siphonic_system');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('project_specification');
    }
};
