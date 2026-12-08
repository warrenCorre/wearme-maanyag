<?php

namespace App\Models;

use Database\Factories\AssistantDailySnapshotFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AssistantDailySnapshot extends Model
{
    /** @use HasFactory<AssistantDailySnapshotFactory> */
    use HasFactory;

    protected $table = 'tbl_assistant_daily_snapshots';

    protected $fillable = [
        'snapshot_date',
        'sales_transaction_count',
        'sales_total',
        'sales_accuracy',
        'inventory_product_count',
        'inventory_total_units',
        'inventory_stock_value',
        'inventory_accuracy',
        'unpaid_pending_count',
        'unpaid_outstanding_balance',
        'unpaid_observed_at',
        'unpaid_accuracy',
        'status',
        'content_hash',
        'origin',
        'stale_reason',
        'stale_detected_at',
        'repair_count',
        'last_repaired_at',
        'captured_at',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date',
            'sales_transaction_count' => 'integer',
            'sales_total' => 'decimal:2',
            'inventory_product_count' => 'integer',
            'inventory_total_units' => 'integer',
            'inventory_stock_value' => 'decimal:2',
            'unpaid_pending_count' => 'integer',
            'unpaid_outstanding_balance' => 'decimal:2',
            'unpaid_observed_at' => 'datetime',
            'stale_detected_at' => 'datetime',
            'repair_count' => 'integer',
            'last_repaired_at' => 'datetime',
            'captured_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeFinal(Builder $query): void
    {
        $query->where('status', 'final');
    }

    /** @param Builder<self> $query */
    public function scopeForDate(Builder $query, string $date): void
    {
        $query->whereDate('snapshot_date', $date);
    }

    public function isFinal(): bool
    {
        return $this->status === 'final';
    }

    public function isStale(): bool
    {
        return $this->status === 'stale';
    }

    public function isInvalid(): bool
    {
        return $this->status === 'invalid';
    }

    public function hasVerifiedSales(): bool
    {
        return $this->isFinal()
            && $this->sales_accuracy === 'exact'
            && $this->sales_transaction_count !== null
            && $this->sales_total !== null;
    }

    public function hasVerifiedInventory(): bool
    {
        return $this->isFinal()
            && $this->inventory_accuracy === 'reconstructed'
            && $this->inventory_product_count !== null
            && $this->inventory_total_units !== null
            && $this->inventory_stock_value !== null;
    }

    public function hasObservableUnpaid(): bool
    {
        return $this->isFinal()
            && in_array($this->unpaid_accuracy, ['exact', 'observed'], true)
            && $this->unpaid_pending_count !== null
            && $this->unpaid_outstanding_balance !== null;
    }
}
