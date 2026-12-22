<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MpesaTransaction extends Model
{
    protected $fillable = [
        'user_id',
        'reference',
        'phone_number',
        'amount',
        'merchant_request_id',
        'checkout_request_id',
        'mpesa_receipt_number',
        'status',
        'result_code',
        'result_description',
        'transaction_date',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'transaction_date' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function callbacks(): HasMany
    {
        return $this->hasMany(MpesaCallback::class, 'transaction_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(MpesaTransactionLog::class, 'transaction_id');
    }
}
