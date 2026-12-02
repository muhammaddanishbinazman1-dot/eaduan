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
        $stafAktif = DB::table('staff')->where('Staff_Status', 'Aktif');
        if ((clone $stafAktif)->exists() && ! $stafAktif->where('Staff_Position', 'Pentadbir Sistem')->exists()) {
            throw new RuntimeException('Migrasi peranan memerlukan sekurang-kurangnya satu akaun Pentadbir Sistem yang aktif.');
        }

        Schema::table('staff', function (Blueprint $table): void {
            $table->enum('Staff_Role', ['Pentadbir Utama', 'Pentadbir', 'Staf'])->default('Staf');
        });

        // Pindahkan hak pentadbiran lama ke peranan dan kekalkan jawatan kerja lain.
        DB::transaction(function (): void {
            DB::table('staff')->where('Staff_Position', 'Ketua Unit Teknologi Maklumat')
                ->update(['Staff_Role' => 'Pentadbir']);
            DB::table('staff')->where('Staff_Position', 'Pentadbir Sistem')
                ->update(['Staff_Role' => 'Pentadbir Utama', 'Staff_Position' => null]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('staff')->where('Staff_Role', 'Pentadbir Utama')->whereNull('Staff_Position')
            ->update(['Staff_Position' => 'Pentadbir Sistem']);

        Schema::table('staff', function (Blueprint $table): void {
            $table->dropColumn('Staff_Role');
        });
    }
};
