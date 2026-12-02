<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    protected $fillable = ['company_id', 'title', 'holiday_date', 'is_optional'];

    protected function casts(): array
    {
        return ['holiday_date' => 'date', 'is_optional' => 'boolean'];
    }
}
