<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    /* Tambah atribut network table */
    public function up(): void
    {
        Schema::table('network', function (Blueprint $table): void {
            $table->decimal('hardware_price', 10, 2)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('network', function (Blueprint $table): void {
            $table->dropColumn('hardware_price');
        });
    }
};
