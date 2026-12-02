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
        $maintenanceIdsWithoutComplaint = DB::table('maintenance')
            ->whereNull('c_ID')
            ->pluck('m_ID');

        if ($maintenanceIdsWithoutComplaint->isNotEmpty()) {
            // Simpan salinan dahulu supaya rekod lama boleh dipulihkan jika diperlukan.
            DB::statement('CREATE TABLE IF NOT EXISTS maintenance_orphan_archive LIKE maintenance');
            DB::statement('INSERT INTO maintenance_orphan_archive SELECT * FROM maintenance WHERE c_ID IS NULL');
            DB::statement('CREATE TABLE IF NOT EXISTS maintenance_status_history_orphan_archive LIKE maintenance_status_history');
            DB::statement(
                'INSERT INTO maintenance_status_history_orphan_archive
                 SELECT * FROM maintenance_status_history
                 WHERE maintenance_id IN (SELECT m_ID FROM maintenance WHERE c_ID IS NULL)'
            );

            DB::table('maintenance_status_history')
                ->whereIn('maintenance_id', $maintenanceIdsWithoutComplaint)
                ->delete();

            DB::table('maintenance')
                ->whereIn('m_ID', $maintenanceIdsWithoutComplaint)
                ->delete();
        }

        Schema::table('maintenance', function (Blueprint $table): void {
            $table->integer('c_ID')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('maintenance', function (Blueprint $table): void {
            $table->integer('c_ID')->nullable()->change();
        });
    }
};
