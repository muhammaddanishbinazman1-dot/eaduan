<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset', function (Blueprint $table): void {
            $table->string('asset_category', 20)
                ->default('main')
                ->after('asset_type');
        });

        DB::table('asset')
            ->whereIn('asset_ID', DB::table('network')->select('asset_ID'))
            ->update(['asset_category' => 'network']);

        DB::table('asset')
            ->whereIn('asset_ID', DB::table('servers')->select('asset_ID'))
            ->update(['asset_category' => 'server']);

        DB::table('asset')
            ->whereIn('asset_ID', DB::table('asset_license')->select('asset_ID'))
            ->update(['asset_category' => 'license']);
    }

    public function down(): void
    {
        Schema::table('asset', function (Blueprint $table): void {
            $table->dropColumn('asset_category');
        });
    }
};
