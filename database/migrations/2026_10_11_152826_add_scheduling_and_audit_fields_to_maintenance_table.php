<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance', function (Blueprint $table): void {
            $table->date('scheduled_date')->nullable();
            $table->text('technician_review')->nullable();
        });

        Schema::create('maintenance_status_history', function (Blueprint $table): void {
            $table->id();
            $table->integer('maintenance_id');
            $table->string('status_from', 50)->nullable();
            $table->string('status_to', 50);
            $table->date('scheduled_date_from')->nullable();
            $table->date('scheduled_date_to')->nullable();
            $table->text('technician_review')->nullable();
            $table->integer('Staff_ID')->nullable();
            $table->dateTime('changed_at');
            $table->index(['maintenance_id', 'changed_at']);
            $table->foreign('maintenance_id')
                ->references('m_ID')
                ->on('maintenance')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_status_history');

        Schema::table('maintenance', function (Blueprint $table): void {
            $table->dropColumn(['scheduled_date', 'technician_review']);
        });
    }
};
