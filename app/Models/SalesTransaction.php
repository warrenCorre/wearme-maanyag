<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SalesTransaction extends Model
{
    /**
     * Name of the global scope that hides cancelled sales from every Eloquent query,
     * so totals, lists and Maanyag answers never count a cancelled sale.
     */
    public const NOT_CANCELLED_SCOPE = 'not_cancelled';

    public const CANCELLED = 'cancelled';

    /**
     * Reasons an Owner may give when cancelling an unpaid sale.
     *
     * @var array<string, string>
     */
    public const CANCEL_REASONS = [
        'returned_to_sender' => 'Returned to sender',
        'customer_cancelled' => 'Customer cancelled',
        'recorded_by_mistake' => 'Recorded by mistake',
    ];

    protected $table = 'tbl_sales_transactions';

    protected $fillable = [
        'transaction_no',
        'sale_type',
        'online_platform',
        'customer_name',
        'customer_contact',
        'delivery_address',
        'total_amount',
        'payment_status',
        'recorded_by',
        'transaction_date',
    ];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::addGlobalScope(self::NOT_CANCELLED_SCOPE, function (Builder $builder): void {
            $builder->where($builder->qualifyColumn('payment_status'), '!=', self::CANCELLED);
        });
    }

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'transaction_date' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesTransactionItem::class, 'transaction_id');
    }

    public function unpaidPayment(): HasOne
    {
        return $this->hasOne(UnpaidPayment::class, 'transaction_id');
    }
}
