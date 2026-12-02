<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_status_history', function (Blueprint $table): void {
            $table->text('technician_review_from')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_status_history', function (Blueprint $table): void {
            $table->dropColumn('technician_review_from');
        });
    }
};
