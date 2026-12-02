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
        Schema::table('notification', function (Blueprint $table): void {
            $table->dropForeign('notification_ibfk_2');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('notification', function (Blueprint $table): void {
            $table->foreign('license_ID', 'notification_ibfk_2')
                ->references('License_ID')
                ->on('license')
                ->restrictOnUpdate()
                ->restrictOnDelete();
        });
    }
};
