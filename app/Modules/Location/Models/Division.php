<?php

namespace App\Modules\Location\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Division extends Model
{
    protected $fillable = ['name', 'code', 'bn_name', 'status'];

    public function districts(): HasMany
    {
        return $this->hasMany(District::class);
    }
}
