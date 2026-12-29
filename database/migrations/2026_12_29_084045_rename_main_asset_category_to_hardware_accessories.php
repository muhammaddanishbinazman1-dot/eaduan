<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hanya nilai kategori lama ditukar; lajur lain dan kategori lain tidak disentuh.
        DB::table('asset')
            ->whereIn('asset_category', ['main', 'Utama', 'Aset Utama'])
            ->update(['asset_category' => 'Hardware_Accessories']);

        Schema::table('asset', function (Blueprint $table) {
            $table->string('asset_category', 20)->default('Hardware_Accessories')->change();
        });
    }

    public function down(): void
    {
        DB::table('asset')
            ->where('asset_category', 'Hardware_Accessories')
            ->update(['asset_category' => 'main']);

        Schema::table('asset', function (Blueprint $table) {
            $table->string('asset_category', 20)->default('main')->change();
        });
    }
};
