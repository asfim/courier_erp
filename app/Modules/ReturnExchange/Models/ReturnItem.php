<?php

namespace App\Modules\ReturnExchange\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'return_request_id',
        'item_name',
        'quantity_returned',
        'condition_status',
        'notes',
    ];

    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class);
    }
}
