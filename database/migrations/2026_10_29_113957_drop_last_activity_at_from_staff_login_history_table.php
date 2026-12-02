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
        Schema::table('staff_login_history', function (Blueprint $table): void {
            $table->dropIndex('staff_login_history_expiry_idx');
            $table->dropColumn('last_activity_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('staff_login_history', function (Blueprint $table): void {
            $table->timestamp('last_activity_at')->nullable();
            $table->index(['logout_at', 'last_activity_at'], 'staff_login_history_expiry_idx');
        });
    }
};
