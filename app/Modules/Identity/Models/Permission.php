<?php

namespace App\Modules\Identity\Models;

use Spatie\Permission\Models\Permission as SpatiePermission;

class Permission extends SpatiePermission
{
    protected $fillable = [
        'name',
        'module',
        'action',
        'display_name',
        'guard_name',
    ];
}
