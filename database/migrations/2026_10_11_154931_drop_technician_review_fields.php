<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance', function (Blueprint $table): void {
            $table->dropColumn('technician_review');
        });

        Schema::table('maintenance_status_history', function (Blueprint $table): void {
            $table->dropColumn(['technician_review_from', 'technician_review']);
        });
    }

    public function down(): void
    {
        Schema::table('maintenance', function (Blueprint $table): void {
            $table->text('technician_review')->nullable();
        });

        Schema::table('maintenance_status_history', function (Blueprint $table): void {
            $table->text('technician_review_from')->nullable();
            $table->text('technician_review')->nullable();
        });
    }
};
