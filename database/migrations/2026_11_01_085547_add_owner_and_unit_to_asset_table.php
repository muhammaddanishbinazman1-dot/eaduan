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
        Schema::table('asset', function (Blueprint $table): void {
            $table->string('asset_owner', 100)->nullable();
            $table->string('asset_sub_unit', 100)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('asset', function (Blueprint $table): void {
            $table->dropColumn(['asset_owner', 'asset_sub_unit']);
        });
    }
};
