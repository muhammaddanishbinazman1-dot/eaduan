<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ServerAssetTypeMigrationTest extends TestCase
{
    public function test_migration_renames_only_the_server_category_asset_type_to_pelayan(): void
    {
        $this->createAssetTable();

        foreach ([
            ['SRV-1', 'server', 'Server'],
            ['SRV-2', 'Server', 'Server'],
            ['SRV-3', 'server', 'Pelayan'],
            ['MAIN-1', 'Hardware_Accessories', 'Server'],
            ['NET-1', 'network', 'Rangkaian'],
        ] as [$assetId, $category, $type]) {
            DB::table('asset')->insert([
                'asset_ID' => $assetId,
                'asset_category' => $category,
                'asset_type' => $type,
            ]);
        }

        $this->runMigration();
        $this->runMigration();

        $this->assertSame(
            [
                'MAIN-1' => 'Server',
                'NET-1' => 'Rangkaian',
                'SRV-1' => 'Pelayan',
                'SRV-2' => 'Pelayan',
                'SRV-3' => 'Pelayan',
            ],
            DB::table('asset')->orderBy('asset_ID')->pluck('asset_type', 'asset_ID')->all()
        );
    }

    private function runMigration(): void
    {
        $migration = require database_path('migrations/2026_11_15_123516_update_server_asset_type_to_pelayan.php');
        $migration->up();
    }

    private function createAssetTable(): void
    {
        Schema::create('asset', function (Blueprint $table): void {
            $table->string('asset_ID')->primary();
            $table->string('asset_category')->nullable();
            $table->string('asset_type')->nullable();
        });
    }
}
