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
        Schema::table('maintenance_status_history', function (Blueprint $table): void {
            $table->string('change_type', 30)->nullable();
            $table->date('m_date_from')->nullable();
            $table->date('m_date_to')->nullable();
            $table->decimal('m_cost-from', 10, 2)->nullable();
            $table->decimal('m_cost_to', 10, 2)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('maintenance_status_history', function (Blueprint $table): void {
            $table->dropColumn(['change_type', 'm_date_from', 'm_date_to', 'm_cost_from', 'm_cost_to']);
        });
    }
};
