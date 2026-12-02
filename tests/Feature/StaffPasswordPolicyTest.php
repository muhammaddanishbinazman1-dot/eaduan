<?php

namespace Tests\Feature;

use App\Http\Controllers\StaffController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StaffPasswordPolicyTest extends TestCase
{
    public function test_new_staff_password_shorter_than_eight_characters_is_rejected(): void
    {
        $this->createStaffTable();

        $response = $this->withSession($this->managerSession())
            ->from(route('staff.index'))
            ->post(route('staff.store'), $this->staffInput(['Staff_Password' => '1234567']));

        $response->assertRedirect(route('staff.index'));
        $response->assertSessionHasErrors([
            'Staff_Password' => 'Kata laluan mesti sekurang-kurangnya 8 aksara.',
        ]);
        $this->assertDatabaseCount('staff', 1);
    }

    public function test_new_staff_password_with_eight_characters_is_saved_hashed(): void
    {
        $this->createStaffTable();

        $response = $this->withSession($this->managerSession())
            ->post(route('staff.store'), $this->staffInput(['Staff_Password' => '12345678']));

        $response->assertRedirect(route('staff.index'));
        $response->assertSessionHas('success', 'Akaun staf IT baru telah berjaya ditambah.');
        $response->assertSessionHas('staff_created', true);
        $storedHash = DB::table('staff')->where('Email', 'baharu@example.test')->value('Staff_Password');
        $this->assertTrue(Hash::check('12345678', $storedHash));
    }

    public function test_changed_staff_password_shorter_than_eight_characters_keeps_the_existing_password(): void
    {
        $this->createStaffTable();
        $originalHash = Hash::make('rahsia');
        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Lama',
            'Staff_Position' => 'Pegawai Teknologi Maklumat',
            'Email' => 'lama@example.test',
            'PhoneNo' => '0198765432',
            'Staff_Status' => 'Aktif',
            'Staff_Password' => $originalHash,
        ]);

        $response = $this->withSession($this->managerSession())
            ->from(route('staff.index'))
            ->put(route('staff.update', 2), $this->staffInput([
                'Staff_Name' => 'Staf Lama',
                'Email' => 'lama@example.test',
                'PhoneNo' => '0198765432',
                'Staff_Password' => '1234567',
                'staff_version' => $this->staffVersion(2),
            ]));

        $response->assertRedirect(route('staff.index'));
        $response->assertSessionHasErrors([
            'Staff_Password' => 'Kata laluan mesti sekurang-kurangnya 8 aksara.',
        ]);
        $this->assertSame($originalHash, DB::table('staff')->where('Staff_ID', 2)->value('Staff_Password'));
    }

    public function test_staff_update_without_a_new_password_keeps_an_existing_shorter_password(): void
    {
        $this->createStaffTable();
        $originalHash = Hash::make('rahsia');
        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Staf Lama',
            'Staff_Position' => 'Pegawai Teknologi Maklumat',
            'Email' => 'lama@example.test',
            'PhoneNo' => '0198765432',
            'Staff_Status' => 'Aktif',
            'Staff_Password' => $originalHash,
        ]);

        $response = $this->withSession($this->managerSession())
            ->put(route('staff.update', 2), $this->staffInput([
                'Staff_Name' => 'Staf Lama Dikemas Kini',
                'Email' => 'lama@example.test',
                'PhoneNo' => '0198765432',
                'staff_version' => $this->staffVersion(2),
            ]));

        $response->assertRedirect(route('staff.index'));
        $this->assertDatabaseHas('staff', ['Staff_ID' => 2, 'Staff_Name' => 'Staf Lama Dikemas Kini']);
        $this->assertSame($originalHash, DB::table('staff')->where('Staff_ID', 2)->value('Staff_Password'));
    }

    public function test_staff_permissions_follow_roles_and_administrators_cannot_escalate_to_primary_administrator(): void
    {
        $this->createStaffTable();
        DB::table('staff')->insert([
            'Staff_ID' => 2,
            'Staff_Name' => 'Pentadbir Biasa',
            'Staff_Position' => 'Juruteknik Komputer',
            'Staff_Role' => 'Pentadbir',
            'Email' => 'pentadbir@example.test',
            'PhoneNo' => '0111111112',
            'Staff_Status' => 'Aktif',
        ]);
        $payload = $this->staffInput(['Staff_Password' => 'contoh-kata-laluan']);
        $admin = ['Staff_ID' => 2, 'last_activity' => time()];

        $this->withSession($admin)->post(route('staff.store'), [...$payload, 'Staff_Role' => 'Pentadbir Utama'])
            ->assertSessionHasErrors('Staff_Role')
            ->assertSessionMissing('_old_input.Staff_Password');
        $this->put(route('staff.update', 1), $payload)->assertForbidden();
        $this->delete(route('staff.destroy', 1))->assertForbidden();

        $this->post(route('staff.store'), [...$payload, 'Staff_Role' => 'Staf'])
            ->assertSessionHasNoErrors()->assertRedirect(route('staff.index'));
        $this->assertDatabaseHas('staff', ['Email' => 'baharu@example.test', 'Staff_Role' => 'Staf']);

        // Sesi lama mesti ikut peranan baharu walaupun jawatan dinaikkan.
        DB::table('staff')->where('Staff_ID', 2)->update([
            'Staff_Role' => 'Staf', 'Staff_Position' => 'Ketua Unit Teknologi Maklumat',
        ]);
        $this->post(route('staff.store'), $payload)->assertForbidden();
        $this->put(route('staff.update', 2), $payload)->assertForbidden();
    }

    public function test_role_migration_preserves_existing_accounts_and_separates_job_positions(): void
    {
        Schema::create('staff', function (Blueprint $table): void {
            $table->increments('Staff_ID');
            $table->string('Staff_Name');
            $table->string('Staff_Position')->nullable();
            $table->string('Staff_Status');
        });
        foreach (['Pentadbir Sistem', 'Ketua Unit Teknologi Maklumat', 'Juruteknik Komputer'] as $position) {
            DB::table('staff')->insert([
                'Staff_Name' => 'Staf '.$position,
                'Staff_Position' => $position,
                'Staff_Status' => 'Aktif',
            ]);
        }

        (require database_path('migrations/2026_11_18_115501_add_role_to_staff_table.php'))->up();

        $this->assertDatabaseCount('staff', 3);
        $this->assertDatabaseHas('staff', ['Staff_ID' => 1, 'Staff_Position' => null, 'Staff_Role' => 'Pentadbir Utama']);
        $this->assertDatabaseHas('staff', ['Staff_ID' => 2, 'Staff_Position' => 'Ketua Unit Teknologi Maklumat', 'Staff_Role' => 'Pentadbir']);
        $this->assertDatabaseHas('staff', ['Staff_ID' => 3, 'Staff_Position' => 'Juruteknik Komputer', 'Staff_Role' => 'Staf']);
    }

    public function test_staff_contact_indexes_preserve_formatted_numbers_and_reject_duplicates(): void
    {
        $this->createStaffTable();
        $migration = require database_path('migrations/2026_11_22_111807_add_unique_contact_indexes_to_staff_table.php');
        $migration->up();

        $staff = DB::table('staff');
        $this->assertSame(0, $staff->insertOrIgnore($this->staffInput(['Email' => 'admin@example.test'])));
        $this->assertSame(0, $staff->insertOrIgnore($this->staffInput(['PhoneNo' => '011-111 1111'])));
        $this->assertSame(1, $staff->insertOrIgnore($this->staffInput(['PhoneNo' => '012-345 6789'])));
        $this->assertDatabaseHas('staff', ['Email' => 'baharu@example.test', 'PhoneNo' => '012-345 6789']);

        $migration->down();
        $this->assertDatabaseHas('staff', ['Email' => 'baharu@example.test', 'PhoneNo' => '012-345 6789']);
    }

    public function test_staff_update_maps_contact_constraint_failure_to_the_phone_field(): void
    {
        $this->createStaffTable();
        DB::table('staff')->insert($this->staffInput());
        (require database_path('migrations/2026_11_22_111807_add_unique_contact_indexes_to_staff_table.php'))->up();

        // Cetuskan konflik selepas validasi supaya ujian menggunakan laluan ralat pangkalan data.
        DB::unprepared('
            CREATE TRIGGER staff_phone_conflict BEFORE UPDATE OF PhoneNo ON staff
            WHEN NEW.Staff_ID = 2
            BEGIN
                UPDATE staff SET PhoneNo = NEW.PhoneNo WHERE Staff_ID = 1;
            END
        ');

        $response = $this->withSession($this->managerSession())
            ->from(route('staff.index'))
            ->put(route('staff.update', 2), $this->staffInput([
                'PhoneNo' => '019-012 3456',
                'Staff_Password' => 'contoh-kata-laluan',
                'staff_version' => $this->staffVersion(2),
            ]));

        $response->assertRedirect(route('staff.index'))
            ->assertSessionHasErrors(['PhoneNo' => 'Nombor telefon ini sudah digunakan oleh staff lain.'])
            ->assertSessionMissing('_old_input.Staff_Password');
        $this->assertDatabaseHas('staff', ['Staff_ID' => 2, 'PhoneNo' => '0123456789']);
        $this->assertDatabaseHas('staff', ['Staff_ID' => 1, 'PhoneNo' => '0111111111']);
    }

    public function test_staff_creation_maps_contact_constraint_failure_to_the_email_field(): void
    {
        $this->createStaffTable();
        (require database_path('migrations/2026_11_22_111807_add_unique_contact_indexes_to_staff_table.php'))->up();
        DB::unprepared('
            CREATE TRIGGER staff_email_conflict BEFORE INSERT ON staff
            BEGIN
                UPDATE staff SET Email = NEW.Email WHERE Staff_ID = 1;
            END
        ');

        $response = $this->withSession($this->managerSession())
            ->from(route('staff.index'))
            ->post(route('staff.store'), $this->staffInput([
                'Staff_Password' => 'contoh-kata-laluan',
            ]));

        $response->assertRedirect(route('staff.index'))
            ->assertSessionHasErrors(['Email' => 'E-mel sudah digunakan.'])
            ->assertSessionMissing('_old_input.Staff_Password');
        $this->assertDatabaseHas('staff', ['Staff_ID' => 1, 'Email' => 'admin@example.test']);
        $this->assertDatabaseCount('staff', 1);
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function staffInput(array $overrides = []): array
    {
        return [
            'Staff_Name' => 'Staf Baharu',
            'Staff_Position' => 'Pegawai Teknologi Maklumat',
            'Email' => 'baharu@example.test',
            'PhoneNo' => '0123456789',
            'Staff_Status' => 'Aktif',
            ...$overrides,
        ];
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

    private function staffVersion(int $staffId): string
    {
        $staff = DB::table('staff')->where('Staff_ID', $staffId)->first();

        return (new \ReflectionMethod(StaffController::class, 'staffEditVersion'))
            ->invoke(app(StaffController::class), $staff);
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
