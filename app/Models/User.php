<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $table = 'tbl_users';

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'address',
        'role',
        'profile_image',
        'status',
    ];

    /** Personal settings and what they are until the person changes them. */
    public const PREFERENCE_DEFAULTS = [
        'text_size' => 'normal',
        'reduce_motion' => false,
        'report_period' => 'daily',
        'maanyag_typing' => true,
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'preferences' => 'array',
        ];
    }

    public function isStoreOwner(): bool
    {
        return $this->role === 'store_owner';
    }

    public function preference(string $key): string|bool
    {
        return $this->preferences[$key] ?? self::PREFERENCE_DEFAULTS[$key];
    }

    public function createdProducts(): HasMany
    {
        return $this->hasMany(Product::class, 'created_by');
    }

    public function updatedProducts(): HasMany
    {
        return $this->hasMany(Product::class, 'updated_by');
    }

    public function salesTransactions(): HasMany
    {
        return $this->hasMany(SalesTransaction::class, 'recorded_by');
    }

    public function unpaidPayments(): HasMany
    {
        return $this->hasMany(UnpaidPayment::class, 'updated_by');
    }

    public function aiAssistantLogs(): HasMany
    {
        return $this->hasMany(AIAssistantLog::class, 'user_id');
    }
}
