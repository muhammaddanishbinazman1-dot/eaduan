<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('asset_disposals', function (Blueprint $table): void {
            // MySQL memerlukan kolasi yang sama seperti asset.asset_ID untuk kekangan asing.
            $table->collation('utf8mb4_general_ci');

            // Satu rekod bagi setiap aset. Nama staf kekal untuk audit selepas akaun dipadam.
            $table->string('asset_ID', 40)->primary();
            $table->text('reason');
            $table->dateTime('disposed_at');
            $table->integer('disposed_by')->nullable();
            $table->string('disposed_by_name');

            $table->foreign('asset_ID')->references('asset_ID')->on('asset')->restrictOnDelete();
            $table->foreign('disposed_by')->references('Staff_ID')->on('staff')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asset_disposals');
    }
};
