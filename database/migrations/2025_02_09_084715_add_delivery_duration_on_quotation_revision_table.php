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
        Schema::table('quotation_revision', function (Blueprint $table) {
            $table->string('delivery_duration')->nullable();
            $table->string('offer_applies')->nullable();
            $table->string('type_of_work')->nullable();
            $table->string('termin_payment')->nullable();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation_revision', function (Blueprint $table) {
            $table->dropColumn('delivery_duration');
            $table->dropColumn('offer_applies');
            $table->dropColumn('type_of_work');
            $table->dropColumn('termin_payment');
        });
    }
};
