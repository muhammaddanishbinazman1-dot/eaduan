<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance', function (Blueprint $table): void {
            $table->enum('maintenance_type', ['kecil', 'berat'])->default('kecil');
        });

        DB::table('maintenance')
            ->where('m_cost', '>', 0)
            ->where(function ($query): void {
                $query->where('m_status', 'Dalam Proses Gantian')
                    ->orWhereExists(function ($history): void {
                        $history->selectRaw('1')
                            ->from('maintenance_status_history as h')
                            ->whereColumn('h.maintenance_id', 'maintenance.m_ID')
                            ->where('h.status_to', 'Dalam Proses Gantian');
                    });
            })
            ->update(['maintenance_type' => 'berat']);
    }

    public function down(): void
    {
        Schema::table('maintenance', function (Blueprint $table): void {
            $table->dropColumn('maintenance_type');
        });
    }
};
