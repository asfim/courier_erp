<?php

namespace App\Modules\HR\Models;

use App\Modules\Organization\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkShift extends Model
{
    protected $fillable = ['company_id', 'name', 'start_time', 'end_time', 'grace_minutes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'grace_minutes' => 'integer'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
