<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HardwareCategoryMigrationTest extends TestCase
{
    public function test_migration_renames_only_the_old_hardware_category_values_and_default(): void
    {
        Schema::create('asset', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('asset_category', 20)->default('main');
        });
        foreach ([
            'A1' => 'main',
            'A2' => 'Utama',
            'A3' => 'Aset Utama',
            'A4' => 'Hardware_Accessories',
            'N1' => 'network',
            'S1' => 'server',
            'L1' => 'license',
        ] as $assetId => $category) {
            DB::table('asset')->insert(['asset_ID' => $assetId, 'asset_category' => $category]);
        }

        $migration = require database_path('migrations/2026_12_29_084045_rename_main_asset_category_to_hardware_accessories.php');
        $migration->up();
        DB::table('asset')->insert(['asset_ID' => 'Z1']);

        $this->assertSame(
            [
                'A1' => 'Hardware_Accessories',
                'A2' => 'Hardware_Accessories',
                'A3' => 'Hardware_Accessories',
                'A4' => 'Hardware_Accessories',
                'L1' => 'license',
                'N1' => 'network',
                'S1' => 'server',
                'Z1' => 'Hardware_Accessories',
            ],
            DB::table('asset')->orderBy('asset_ID')->pluck('asset_category', 'asset_ID')->all()
        );
    }
}
