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
        Schema::create('project_dce_pic', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('pic_id');
            $table->string('project_id');
            $table->boolean('is_pic_internal')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('project_dce_pic');
    }
};
