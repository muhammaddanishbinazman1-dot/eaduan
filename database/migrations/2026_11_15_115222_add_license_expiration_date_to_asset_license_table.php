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
        // Boleh kosong: rekod lama tiada tarikh ini dan tidak diteka.
        Schema::table('asset_license', function (Blueprint $table): void {
            $table->date('license_expiration_date')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('asset_license', function (Blueprint $table): void {
            $table->dropColumn('license_expiration_date');
        });
    }
};
