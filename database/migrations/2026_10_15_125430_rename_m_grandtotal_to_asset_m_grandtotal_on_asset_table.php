<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'ALTER TABLE asset CHANGE m_grandtotal asset_m_grandtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00'
        );
    }

    public function down(): void
    {
        DB::statement(
            'ALTER TABLE asset CHANGE asset_m_grandtotal m_grandtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00'
        );
    }
};
