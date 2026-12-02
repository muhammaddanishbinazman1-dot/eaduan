<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_status_history', function (Blueprint $table): void {
            $table->foreign('Staff_ID')
                ->references('Staff_ID')
                ->on('staff')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_status_history', function (Blueprint $table): void {
            $table->dropForeign(['Staff_ID']);
        });
    }
};
