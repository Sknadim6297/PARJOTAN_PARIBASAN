<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    public const ADMIN = 'admin';

    public const MASTER_FRANCHISE = 'master_franchise';

    public const FRANCHISE = 'franchise';

    public const ALL = [self::ADMIN, self::MASTER_FRANCHISE, self::FRANCHISE];
}
