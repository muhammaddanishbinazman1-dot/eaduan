<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('
            INSERT INTO maintenance_status_history (
                maintenance_id,
                status_from,
                status_to,
                scheduled_date_from,
                scheduled_date_to,
                Staff_ID,
                changed_at
            )
            SELECT
                m.m_ID,
                m.m_status,
                m.m_status,
                latest.scheduled_date_to,
                m.scheduled_date,
                m.Staff_ID,
                CURRENT_TIMESTAMP
            FROM maintenance AS m
            LEFT JOIN (
                SELECT history.maintenance_id, history.scheduled_date_to
                FROM maintenance_status_history AS history
                INNER JOIN (
                    SELECT maintenance_id, MAX(id) AS latest_id
                    FROM maintenance_status_history
                    GROUP BY maintenance_id
                ) AS latest_history ON latest_history.latest_id = history.id
            ) AS latest ON latest.maintenance_id = m.m_ID
            WHERE m.scheduled_date IS NOT NULL
                AND (
                    latest.maintenance_id IS NULL
                    OR NOT (latest.scheduled_date_to <=> m.scheduled_date)
                )
        ');

        Schema::table('asset', function (Blueprint $table): void {
            $table->decimal('m_grandtotal', 14, 2)->default(0);
        });

        DB::statement('
            UPDATE asset AS a
            SET m_grandtotal = (
                SELECT COALESCE(SUM(m.m_cost), 0)
                FROM maintenance AS m
                WHERE m.asset_ID = a.asset_ID
            )
        ');

        Schema::table('maintenance', function (Blueprint $table): void {
            $table->dropColumn('scheduled_date');
        });
    }

    public function down(): void
    {
        Schema::table('maintenance', function (Blueprint $table): void {
            $table->date('scheduled_date')->nullable();
        });

        DB::statement('
            UPDATE maintenance AS m
            SET scheduled_date = (
                SELECT history.scheduled_date_to
                FROM maintenance_status_history AS history
                WHERE history.maintenance_id = m.m_ID
                ORDER BY history.id DESC
                LIMIT 1
            )
        ');

        Schema::table('asset', function (Blueprint $table): void {
            $table->dropColumn('m_grandtotal');
        });
    }
};
