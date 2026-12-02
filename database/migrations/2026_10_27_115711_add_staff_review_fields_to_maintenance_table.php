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
        Schema::table('maintenance', function (Blueprint $table): void {
            $table->text('staff_review')->nullable();
            $table->integer('staff_review_by')->nullable();

            $table->foreign('staff_review_by')->references('Staff_ID')->on('staff')->restrictOnDelete();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('maintenance', function (Blueprint $table): void {
            $table->dropForeign(['staff_review_by']);
            $table->dropColumn(['staff_review', 'staff_review_by']);
        });
    }
};
