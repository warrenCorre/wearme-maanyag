<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Items of a paid sale that came back, and the money returned for them. */
class SaleRefund extends Model
{
    /** @var array<string, string> */
    public const REASONS = [
        'wrong_item' => 'Wrong item',
        'damage_not_shown' => 'Damage not shown',
        'other_agreement' => 'Other agreement',
        'recorded_by_mistake' => 'Recorded by mistake',
    ];

    protected $table = 'tbl_sale_refunds';

    public const UPDATED_AT = null;

    protected $fillable = [
        'transaction_id',
        'amount',
        'reason',
        'restocked',
        'refunded_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'restocked' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function salesTransaction(): BelongsTo
    {
        return $this->belongsTo(SalesTransaction::class, 'transaction_id')->withoutGlobalScope(SalesTransaction::NOT_CANCELLED_SCOPE);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleRefundItem::class, 'refund_id')->orderBy('id');
    }

    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by')->withTrashed();
    }

    /** For example "1 × Denim jacket, 2 × Beanie". */
    public function itemSummary(): string
    {
        return $this->items->map(fn (SaleRefundItem $item): string => $item->quantity.' × '.($item->product?->product_name ?? 'Removed product'))->implode(', ');
    }
}
