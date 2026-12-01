<?php

namespace App\Modules\Settlement\Models;

use App\Models\User;
use App\Modules\Merchant\Models\Merchant;
use App\Modules\Parcel\Models\Parcel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantWalletTransaction extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'merchant_wallet_id',
        'merchant_id',
        'parcel_id',
        'merchant_settlement_id',
        'created_by',
        'transaction_number',
        'transaction_type',
        'direction',
        'amount',
        'balance_after',
        'idempotency_key',
        'description',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Merchant wallet ledger entries are immutable and cannot be modified.');
        });

        static::deleting(function (): void {
            throw new \LogicException('Merchant wallet ledger entries cannot be deleted.');
        });
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(MerchantWallet::class, 'merchant_wallet_id');
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(MerchantSettlement::class, 'merchant_settlement_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
