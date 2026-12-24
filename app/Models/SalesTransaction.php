<?php

namespace App\Models;

use App\Services\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class SalesTransaction extends Model
{
    /**
     * Name of the global scope that hides cancelled and fully refunded sales from every Eloquent query,
     * so totals, lists and Maanyag answers never count them.
     */
    public const NOT_CANCELLED_SCOPE = 'not_cancelled';

    public const CANCELLED = 'cancelled';

    /** Every item came back. A partly refunded sale stays paid, with only what the customer kept. */
    public const REFUNDED = 'refunded';

    /** Statuses that no total counts. Raw queries must leave these out themselves. */
    public const NOT_COUNTED = [self::CANCELLED, self::REFUNDED];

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
        'form_key',
    ];

    protected $hidden = [
        'form_key',
    ];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::addGlobalScope(self::NOT_CANCELLED_SCOPE, function (Builder $builder): void {
            $builder->whereNotIn($builder->qualifyColumn('payment_status'), self::NOT_COUNTED);
        });
    }

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'transaction_date' => 'datetime',
        ];
    }

    /** A number that no other sale has, cancelled and refunded ones included. */
    public static function newNumber(): string
    {
        do {
            $number = 'WM'.now()->format('ymdHis').Str::upper(Str::random(3));
        } while (self::withoutGlobalScope(self::NOT_CANCELLED_SCOPE)->where('transaction_no', $number)->exists());

        return $number;
    }

    /** The status to show: a paid sale with something refunded says so. Load `refunds` first. */
    public function displayStatus(): string
    {
        return $this->payment_status === 'paid' && $this->refunds->isNotEmpty() ? 'partly_refunded' : $this->payment_status;
    }

    /**
     * What the refund window needs. Load `items.product`, `refunds.items.product` and `refunds.refundedBy` first.
     *
     * @return array{number: string, url: string, total: string, items: list<array{id: int, name: string, quantity: int, cents: int}>, refunds: list<array{title: string, items: string, detail: string}>}
     */
    public function refundDetails(): array
    {
        return [
            'number' => $this->transaction_no,
            'url' => route('sales.refund', $this),
            'total' => (string) $this->total_amount,
            'items' => $this->payment_status !== 'paid' ? [] : $this->items->map(fn (SalesTransactionItem $item): array => [
                'id' => $item->id, 'name' => $item->product?->product_name ?? 'Removed product',
                'quantity' => $item->quantity, 'cents' => Money::toCents($item->unit_price),
            ])->values()->all(),
            'refunds' => $this->refunds->map(fn (SaleRefund $refund): array => [
                'title' => '₱'.number_format((float) $refund->amount, 2).' · '.$refund->created_at->copy()->setTimezone('Asia/Manila')->format('M j, Y g:i A'),
                'items' => $refund->itemSummary(),
                'detail' => (SaleRefund::REASONS[$refund->reason] ?? 'Other').' · '.($refund->restocked ? 'Back in stock' : 'Not back in stock').' · '.($refund->refundedBy?->name ?? '-'),
            ])->values()->all(),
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

    public function refunds(): HasMany
    {
        return $this->hasMany(SaleRefund::class, 'transaction_id')->orderBy('id');
    }

    public function unpaidPayment(): HasOne
    {
        return $this->hasOne(UnpaidPayment::class, 'transaction_id');
    }
}
