<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('asset', function (Blueprint $table): void {
            $table->enum('asset_status', [
                'Baik',
                'Rosak',
                'Bermasalah',
                'Dalam Penyelenggaraan',
                'Dalam Gantian',
                'Selesai',
                'Digantikan',
                'Dilupuskan',
            ])->nullable()->default('Baik')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('asset')
            ->where('asset_status', 'Bermasalah')
            ->update(['asset_status' => 'Rosak']);

        DB::table('asset')
            ->where('asset_status', 'Dalam Gantian')
            ->update(['asset_status' => 'Digantikan']);

        Schema::table('asset', function (Blueprint $table): void {
            $table->enum('asset_status', [
                'Baik',
                'Rosak',
                'Dalam Penyelenggaraan',
                'Selesai',
                'Digantikan',
                'Dilupuskan',
            ])->nullable()->default('Baik')->change();
        });
    }
};
