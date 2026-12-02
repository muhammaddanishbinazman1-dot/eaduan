<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OBSOLETE_STATUSES = ['Rosak', 'Digantikan'];

    public function up(): void
    {
        foreach ([
            'asset' => 'asset_status',
            'network' => 'hardware_status',
            'servers' => 'server_status',
        ] as $table => $column) {
            if (DB::table($table)->whereIn($column, self::OBSOLETE_STATUSES)->exists()) {
                throw new RuntimeException(
                    "Cannot remove obsolete asset statuses while {$table}.{$column} still uses them."
                );
            }
        }

        Schema::table('asset', function (Blueprint $table): void {
            $table->enum('asset_status', [
                'Baik',
                'Bermasalah',
                'Dalam Penyelenggaraan',
                'Dalam Gantian',
                'Selesai',
                'Dilupuskan',
            ])->nullable()->default('Baik')->change();
        });

        Schema::table('network', function (Blueprint $table): void {
            $table->enum('hardware_status', [
                'Baik',
                'Bermasalah',
                'Dalam Penyelenggaraan',
                'Dalam Gantian',
                'Selesai',
                'Dilupuskan',
            ])->nullable()->default('Baik')->change();
        });

        Schema::table('servers', function (Blueprint $table): void {
            $table->enum('server_status', [
                'Baik',
                'Bermasalah',
                'Dalam Penyelenggaraan',
                'Dalam Gantian',
                'Selesai',
                'Dilupuskan',
            ])->nullable()->default('Baik')->change();
        });
    }

    public function down(): void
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

        Schema::table('network', function (Blueprint $table): void {
            $table->enum('hardware_status', [
                'Baik',
                'Rosak',
                'Bermasalah',
                'Dalam Penyelenggaraan',
                'Dalam Gantian',
                'Selesai',
                'Dilupuskan',
            ])->nullable()->default('Baik')->change();
        });

        Schema::table('servers', function (Blueprint $table): void {
            $table->enum('server_status', [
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
};
