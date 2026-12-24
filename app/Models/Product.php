<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use SoftDeletes;

    protected $table = 'tbl_products';

    protected $fillable = [
        'product_code',
        'product_name',
        'category_id',
        'description',
        'collection_date',
        'price',
        'quantity',
        'low_stock_threshold',
        'image',
        'status',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'collection_date' => 'date',
            'price' => 'decimal:2',
            'quantity' => 'integer',
            'low_stock_threshold' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    /** The next automatic code, such as WM-0012. Archived products keep theirs, and codes typed by hand are ignored. */
    public static function nextCode(): string
    {
        $highest = self::withTrashed()->where('product_code', 'like', 'WM-%')->pluck('product_code')
            ->map(fn (string $code): int => preg_match('/^WM-(\d{4,9})$/i', $code, $match) === 1 ? (int) $match[1] : 0)
            ->max() ?? 0;

        return sprintf('WM-%04d', $highest + 1);
    }

    /** The photo's web address on the public disk (local storage or a Cloud bucket), or null when there is none. */
    public function imageUrl(): ?string
    {
        return blank($this->image) ? null : Storage::disk('public')->url($this->image);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function salesTransactionItems(): HasMany
    {
        return $this->hasMany(SalesTransactionItem::class, 'product_id');
    }

    public function saleRefundItems(): HasMany
    {
        return $this->hasMany(SaleRefundItem::class, 'product_id');
    }

    public function inventoryAdjustments(): HasMany
    {
        return $this->hasMany(InventoryAdjustment::class, 'product_id');
    }
}
