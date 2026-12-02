<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('network as network')->join('asset as asset', 'asset.asset_ID', '=', 'network.asset_ID')
            ->update(['network.hardware_price' => DB::raw('asset.asset_cost')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
