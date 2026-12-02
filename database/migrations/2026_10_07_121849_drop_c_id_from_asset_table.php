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
        Schema::table('asset', function (Blueprint $table) {
            $table->dropForeign('asset_ibfk_2');
            $table->dropIndex('c_ID');
            $table->dropColumn('c_ID');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('asset', function (Blueprint $table) {
            $table->integer('c_ID')->nullable();
            $table->index('c_ID');
            $table->foreign('c_ID', 'asset_ibfk_2')
                ->references('c_ID')
                ->on('complaint');
        });
    }
};
