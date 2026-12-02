<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ValidationLanguageTest extends TestCase
{
    public function test_application_uses_malay_as_its_default_language(): void
    {
        $this->assertSame('ms', app()->getLocale());
    }

    public function test_required_field_errors_use_malay_field_names(): void
    {
        $this->createStaffTable();

        $response = $this->withSession($this->managerSession())
            ->from(route('staff.index'))
            ->post(route('staff.store'), []);

        $response->assertSessionHasErrors([
            'Staff_Name' => 'Nama staf wajib diisi.',
            'Email' => 'E-mel wajib diisi.',
            'PhoneNo' => 'Nombor telefon wajib diisi.',
        ]);
    }

    public function test_unique_email_error_is_shown_in_malay(): void
    {
        $this->createStaffTable();

        $response = $this->withSession($this->managerSession())
            ->from(route('staff.index'))
            ->post(route('staff.store'), [
                'Staff_Name' => 'Staf Baharu',
                'Staff_Position' => 'Pegawai Teknologi Maklumat',
                'Email' => 'admin@example.test',
                'PhoneNo' => '0123456789',
                'Staff_Status' => 'Aktif',
                'Staff_Password' => '12345678',
            ]);

        $response->assertSessionHasErrors(['Email' => 'E-mel sudah digunakan.']);
        $this->assertDatabaseCount('staff', 1);
    }

    public function test_standard_error_pages_use_malay_titles(): void
    {
        $response = $this->get('/halaman-yang-tidak-wujud');

        $response->assertNotFound();
        $response->assertSee('Tidak Ditemui');
    }

    /**
     * @return array<string, int|string>
     */
    private function managerSession(): array
    {
        return [
            'Staff_ID' => 1,
            'Staff_Name' => 'Pentadbir Sistem',
            'Staff_Position' => 'Pentadbir Sistem',
            'last_activity' => time(),
        ];
    }

    private function createStaffTable(): void
    {
        Schema::create('staff', function (Blueprint $table): void {
            $table->string('Staff_Role')->default('Staf');
            $table->unsignedInteger('Staff_ID')->primary();
            $table->string('Staff_Name');
            $table->string('Staff_Password')->nullable();
            $table->string('Staff_Position');
            $table->string('Email')->nullable();
            $table->string('PhoneNo')->nullable();
            $table->string('Staff_Status');
        });

        DB::table('staff')->insert([
            'Staff_ID' => 1,
            'Staff_Name' => 'Pentadbir Sistem',
            'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
            'Staff_Role' => 'Pentadbir Utama',
            'Email' => 'admin@example.test',
            'PhoneNo' => '0111111111',
            'Staff_Status' => 'Aktif',
        ]);
    }
}
