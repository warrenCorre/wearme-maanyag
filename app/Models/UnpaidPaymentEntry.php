<?php

namespace App\Models;

use Database\Factories\UnpaidPaymentEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UnpaidPaymentEntry extends Model
{
    /** @use HasFactory<UnpaidPaymentEntryFactory> */
    use HasFactory;

    protected $table = 'tbl_unpaid_payment_entries';

    protected $fillable = [
        'unpaid_payment_id',
        'amount',
        'balance_after',
        'entry_type',
        'recorded_by',
        'created_at',
    ];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function unpaidPayment(): BelongsTo
    {
        return $this->belongsTo(UnpaidPayment::class, 'unpaid_payment_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
