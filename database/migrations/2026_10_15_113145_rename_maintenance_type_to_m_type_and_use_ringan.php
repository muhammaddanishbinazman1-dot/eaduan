<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            "ALTER TABLE maintenance CHANGE maintenance_type m_type ENUM('kecil', 'ringan', 'berat') NOT NULL DEFAULT 'ringan'"
        );

        DB::statement(
            "UPDATE maintenance SET m_type = CASE WHEN m_cost > 0 THEN 'berat' ELSE 'ringan' END"
        );

        DB::statement(
            "ALTER TABLE maintenance MODIFY m_type ENUM('ringan', 'berat') NOT NULL DEFAULT 'ringan'"
        );
    }

    public function down(): void
    {
        DB::statement(
            "ALTER TABLE maintenance MODIFY m_type ENUM('kecil', 'ringan', 'berat') NOT NULL DEFAULT 'ringan'"
        );

        DB::statement(
            "UPDATE maintenance SET m_type = 'kecil' WHERE m_type = 'ringan'"
        );

        DB::statement(
            "ALTER TABLE maintenance CHANGE m_type maintenance_type ENUM('kecil', 'berat') NOT NULL DEFAULT 'kecil'"
        );
    }
};
