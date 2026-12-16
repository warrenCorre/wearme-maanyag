<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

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
        'theme' => 'device',
        'text_size' => 'normal',
        'reduce_motion' => false,
        'report_period' => 'daily',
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

    /** Where the photo is stored, or null when the account has none. New accounts start with a placeholder name. */
    public function photoPath(): ?string
    {
        return in_array($this->profile_image, [null, '', 'default-profile.png'], true) ? null : $this->profile_image;
    }

    public function photoUrl(): ?string
    {
        return $this->photoPath() === null ? null : Storage::disk('public')->url($this->photoPath());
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
