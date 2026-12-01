<?php

namespace App\Modules\Settlement\Models;

use App\Modules\Merchant\Models\Merchant;
use App\Modules\Organization\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MerchantWallet extends Model
{
    protected $fillable = [
        'company_id',
        'merchant_id',
        'total_cod_credited',
        'total_charges_debited',
        'total_settled',
        'pending_settlement_balance',
        'available_balance',
        'last_transaction_at',
    ];

    protected function casts(): array
    {
        return [
            'total_cod_credited' => 'decimal:2',
            'total_charges_debited' => 'decimal:2',
            'total_settled' => 'decimal:2',
            'pending_settlement_balance' => 'decimal:2',
            'available_balance' => 'decimal:2',
            'last_transaction_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(MerchantWalletTransaction::class)->orderByDesc('id');
    }
}
