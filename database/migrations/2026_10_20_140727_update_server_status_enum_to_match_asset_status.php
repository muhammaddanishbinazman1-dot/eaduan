<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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

    public function down(): void
    {
        $oldStatuses = ['Baik', 'Rosak', 'Dalam Penyelenggaraan'];

        if (
            DB::table('servers')
                ->whereNotNull('server_status')
                ->whereNotIn('server_status', $oldStatuses)
                ->exists()
        ) {
            throw new RuntimeException(
                'Cannot roll back the server status enum while newer statuses are in use.'
            );
        }

        Schema::table('servers', function (Blueprint $table): void {
            $table->enum('server_status', $oldStatuses)
                ->nullable()
                ->default('Baik')
                ->change();
        });
    }
};
