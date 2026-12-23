<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryAdjustment extends Model
{
    /**
     * Restock written when the Owner cancels an unpaid sale. It reverses a sale,
     * so it is listed in the history but left out of "non-sales adjustment" totals.
     */
    public const REASON_SALE_CANCELLED = 'sale_cancelled';

    /** Restock written when the Owner refunds a paid sale and puts the items back. */
    public const REASON_SALE_REFUNDED = 'sale_refunded';

    /** Stock that came back from a sale, which is not a "non-sales adjustment". */
    public const SALE_REVERSALS = [self::REASON_SALE_CANCELLED, self::REASON_SALE_REFUNDED];

    protected $table = 'tbl_inventory_adjustments';

    protected $fillable = [
        'product_id',
        'adjusted_by',
        'direction',
        'quantity',
        'quantity_before',
        'quantity_after',
        'reason',
        'reason_kind',
    ];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'quantity_before' => 'integer',
            'quantity_after' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id')->withTrashed();
    }

    public function adjustedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by')->withTrashed();
    }
}
