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
                'Dalam Penyelenggaraan',
                'Selesai',
                'Digantikan',
                'Dilupuskan',
            ])->nullable()->default('Baik')->change();
        });

        DB::table('asset')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('maintenance')
                    ->whereColumn('maintenance.asset_ID', 'asset.asset_ID');
            })
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('maintenance')
                    ->whereColumn('maintenance.asset_ID', 'asset.asset_ID')
                    ->where(function ($unfinished): void {
                        $unfinished->where('maintenance.m_status', '<>', 'Selesai')
                            ->orWhereNull('maintenance.m_status');
                    });
            })
            ->update(['asset_status' => 'Selesai']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('asset')
            ->where('asset_status', 'Selesai')
            ->update(['asset_status' => 'Dalam Penyelenggaraan']);

        Schema::table('asset', function (Blueprint $table): void {
            $table->enum('asset_status', [
                'Baik',
                'Rosak',
                'Dalam Penyelenggaraan',
                'Digantikan',
                'Dilupuskan',
            ])->nullable()->default('Baik')->change();
        });
    }
};
