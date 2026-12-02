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
        Schema::create('staff_login_history', function (Blueprint $table): void {
            $table->id();
            $table->integer('Staff_ID');
            $table->timestamp('login_at');
            $table->timestamp('logout_at')->nullable();

            $table->foreign('Staff_ID')->references('Staff_ID')->on('staff')->restrictOnDelete();
            $table->index(['Staff_ID', 'login_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('staff_login_history');
    }
};
