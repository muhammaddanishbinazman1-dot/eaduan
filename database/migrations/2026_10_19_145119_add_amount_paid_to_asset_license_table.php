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
        Schema::table('asset_license', function (Blueprint $table): void {
            $table->decimal('amount_paid', 10, 2)->nullable()->after('renew_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('asset_license', function (Blueprint $table): void {
            $table->dropColumn('amount_paid');
        });
    }
};
