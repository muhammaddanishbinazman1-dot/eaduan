<?php

namespace App\Models;

enum StaffRole: string
{
    case PrimaryAdministrator = 'Pentadbir Utama';
    case Administrator = 'Pentadbir';
    case Staff = 'Staf';

    public function canManage(): bool
    {
        return $this !== self::Staff;
    }
}
