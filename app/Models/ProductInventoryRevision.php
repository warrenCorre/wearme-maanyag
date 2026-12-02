<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductInventoryRevision extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'product_id', 'product_code', 'product_name', 'quantity', 'price',
        'low_stock_threshold', 'collection_date', 'available', 'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer', 'quantity' => 'integer', 'price' => 'decimal:2',
            'low_stock_threshold' => 'integer', 'available' => 'boolean',
            'collection_date' => 'date', 'recorded_at' => 'datetime',
        ];
    }
}
