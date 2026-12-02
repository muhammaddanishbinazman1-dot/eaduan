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
        Schema::table('network', function (Blueprint $table): void {
            $table->enum('hardware_status',
                ['Baik', 'Rosak', 'Bermasalah', 'Dalam Penyelenggaraan', 'Dalam Gantian', 'Selesai'])->nullable()->default('Baik')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $oldStatuses = [
            'Baik',
            'Rosak',
            'Dalam Penyelenggaraan',
        ];

        if (
            DB::table('network')
                ->whereNotNull('hardware_status')
                ->whereNotIn('hardware_status', $oldStatuses)
                ->exists()
        ) {
            throw new RuntimeException(
                'Tidak boleh rollback kerana status rangkaian baharu masih digunakan.'
            );
        }

        Schema::table('network', function (Blueprint $table): void {
            $table->enum('hardware_status', $oldStatuses)
                ->nullable()
                ->default('Baik')
                ->change();
        });
    }
};
