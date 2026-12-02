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
        Schema::table('complaint', function (Blueprint $table): void {
            $table->string('c_reporter_position', 100)->nullable();
            $table->date('c_damage_date')->nullable();
        });

        Schema::table('maintenance', function (Blueprint $table): void {
            $table->decimal('previous_m_total', 14, 2)->nullable();
            $table->decimal('estimated_m_cost', 10, 2)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('maintenance', function (Blueprint $table): void {
            $table->dropColumn(['previous_m_total', 'estimated_m_cost']);
        });

        Schema::table('complaint', function (Blueprint $table): void {
            $table->dropColumn(['c_reporter_position', 'c_damage_date']);
        });
    }
};
