<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const EXISTING_STATUSES = [
        'Baik',
        'Bermasalah',
        'Dalam Penyelenggaraan',
        'Dalam Gantian',
        'Selesai',
        'Dilupuskan',
    ];

    public function up(): void
    {
        Schema::table('asset', function (Blueprint $table): void {
            $table->enum('asset_status', [...self::EXISTING_STATUSES, 'Dipadam'])
                ->nullable()
                ->default('Baik')
                ->change();
        });
    }

    public function down(): void
    {
        if (DB::table('asset')->where('asset_status', 'Dipadam')->exists()) {
            throw new \RuntimeException(
                'Rollback disekat kerana masih ada aset berstatus Dipadam.'
            );
        }

        Schema::table('asset', function (Blueprint $table): void {
            $table->enum('asset_status', self::EXISTING_STATUSES)
                ->nullable()
                ->default('Baik')
                ->change();
        });
    }
};
