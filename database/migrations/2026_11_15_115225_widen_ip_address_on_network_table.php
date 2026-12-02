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
        // Muatkan alamat IPv6 (sehingga 45 aksara) seperti yang sudah diterima oleh borang.
        Schema::table('network', function (Blueprint $table): void {
            $table->string('ip_address', 45)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Sengaja dibiarkan: mengecilkan semula medan boleh memotong alamat IP yang sudah disimpan.
    }
};
