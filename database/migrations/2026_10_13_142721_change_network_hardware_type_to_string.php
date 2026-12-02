<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('network', function (Blueprint $table): void {
            $table->string('hardware_type', 100)
                ->nullable(false)
                ->change();
        });
    }

    public function down(): void
    {
        $hasCustomHardwareTypes = DB::table('network')
            ->whereNotIn('hardware_type', ['Switch', 'Router', 'Firewall', 'Access Point'])
            ->exists();

        if ($hasCustomHardwareTypes) {
            throw new RuntimeException(
                'Cannot roll back: NETWORK.hardware_type contains custom values not supported by its previous enum.'
            );
        }

        Schema::table('network', function (Blueprint $table): void {
            $table->enum('hardware_type', ['Switch', 'Router', 'Firewall', 'Access Point'])
                ->nullable(false)
                ->change();
        });
    }
};
