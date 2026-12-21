<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_deletions', function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_general_ci');

            $table->id('delete_id');
            $table->dateTime('delete_at');
            $table->integer('delete_by');
            $table->string('asset_id', 40)->unique();

            $table->foreign('asset_id')
                ->references('asset_ID')
                ->on('asset')
                ->restrictOnDelete();

            $table->foreign('delete_by')
                ->references('Staff_ID')
                ->on('staff')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('asset_deletions')->exists()) {
            throw new \RuntimeException(
                'Rollback disekat kerana jadual masih mengandungi rekod audit.'
            );
        }

        Schema::dropIfExists('asset_deletions');
    }
};
