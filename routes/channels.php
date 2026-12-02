<?php

/* Kawal saluran reverb untuk notifikasi staf */
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel(
    'staff-notifications',
    static fn (GenericUser $staff): bool => (int) $staff->getAuthIdentifier() > 0,
    ['guards' => ['staff-session']],
);
