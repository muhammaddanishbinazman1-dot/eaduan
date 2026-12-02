<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /* Kategori pelayan yang pernah disimpan dalam pangkalan data. */
    private const SERVER_CATEGORIES = ['server', 'Server', 'Pelayan'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Hanya aset kategori pelayan; jenis aset utama yang ditaip pengguna tidak disentuh.
        DB::table('asset')
            ->whereIn('asset_category', self::SERVER_CATEGORIES)
            ->where('asset_type', 'Server')
            ->update(['asset_type' => 'Pelayan']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('asset')
            ->whereIn('asset_category', self::SERVER_CATEGORIES)
            ->where('asset_type', 'Pelayan')
            ->update(['asset_type' => 'Server']);
    }
};
