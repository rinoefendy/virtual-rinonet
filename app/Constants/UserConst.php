<?php

namespace App\Constants;

class UserConst
{
    const SUPERADMIN = 1;

    const DEFAULT_PASSWORD = '12312345';

    public static function getAccessTypes(): array
    {
        return [
            self::SUPERADMIN => 'Super Admin',
        ];
    }

    public static function getAppAccessTypes(): array
    {
        return self::getAccessTypes();
    }
}
