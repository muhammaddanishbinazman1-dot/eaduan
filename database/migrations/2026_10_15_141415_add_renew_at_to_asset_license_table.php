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
        Schema::table('asset_license', function (Blueprint $table): void {
            $table->index(['asset_ID', 'License_ID'], 'asset_license_asset_license_lookup');
        });

        Schema::table('asset_license', function (Blueprint $table): void {
            $table->dropPrimary();
        });

        Schema::table('asset_license', function (Blueprint $table): void {
            $table->bigIncrements('asset_license_ID')->first();
            $table->date('renew_at')->nullable()->after('tarikh_pasang');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasDuplicateLicenseHistory = DB::table('asset_license')
            ->select('asset_ID', 'License_ID')
            ->groupBy('asset_ID', 'License_ID')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicateLicenseHistory) {
            throw new RuntimeException(
                'Cannot remove license renewal history while repeated asset/license records exist.'
            );
        }

        Schema::table('asset_license', function (Blueprint $table): void {
            $table->dropColumn('renew_at');
        });

        Schema::table('asset_license', function (Blueprint $table): void {
            $table->dropPrimary();
        });

        Schema::table('asset_license', function (Blueprint $table): void {
            $table->dropColumn('asset_license_ID');
            $table->dropIndex('asset_license_asset_license_lookup');
            $table->primary(['asset_ID', 'License_ID']);
        });
    }
};
