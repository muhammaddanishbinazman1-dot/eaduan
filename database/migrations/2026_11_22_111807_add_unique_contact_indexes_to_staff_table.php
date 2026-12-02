<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NORMALIZED_PHONE = "REPLACE(REPLACE(PhoneNo, ' ', ''), '-', '')";

    public function up(): void
    {
        $phone = self::NORMALIZED_PHONE;

        // Hentikan migrasi jika rekod lama bercanggah. Nilai asal staf dikekalkan.
        foreach (['Email' => 'e-mel', $phone => 'telefon'] as $expression => $field) {
            if (DB::table('staff')->selectRaw('1')->whereRaw("$expression IS NOT NULL")
                ->groupByRaw($expression)->havingRaw('COUNT(*) > 1')->exists()) {
                throw new RuntimeException("Kekangan unik staf tidak dapat ditambah: terdapat $field pendua.");
            }
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::transaction(function () use ($phone): void {
                DB::statement("ALTER TABLE staff ADD COLUMN PhoneNoNormalized VARCHAR(15) GENERATED ALWAYS AS ($phone) VIRTUAL");
                DB::statement('CREATE UNIQUE INDEX staff_email_unique ON staff (Email)');
                DB::statement('CREATE UNIQUE INDEX staff_phone_normalized_unique ON staff (PhoneNoNormalized)');
            });

            return;
        }

        // Satu ALTER memasang kedua-dua indeks bersama lajur terjana, tanpa mengemas kini rekod staf.
        DB::statement("
            ALTER TABLE staff
                ADD COLUMN PhoneNoNormalized VARCHAR(15) GENERATED ALWAYS AS ($phone) VIRTUAL,
                ADD UNIQUE INDEX staff_email_unique (Email),
                ADD UNIQUE INDEX staff_phone_normalized_unique (PhoneNoNormalized)
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::transaction(function (): void {
                DB::statement('DROP INDEX staff_email_unique');
                DB::statement('DROP INDEX staff_phone_normalized_unique');
                DB::statement('ALTER TABLE staff DROP COLUMN PhoneNoNormalized');
            });

            return;
        }

        DB::statement('
            ALTER TABLE staff
                DROP INDEX staff_email_unique,
                DROP INDEX staff_phone_normalized_unique,
                DROP COLUMN PhoneNoNormalized
        ');
    }
};
