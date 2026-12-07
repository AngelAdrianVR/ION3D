<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    public const TYPES = [
        'percentage' => 'Porcentaje',
        'fixed' => 'Cantidad fija',
    ];

    protected $fillable = [
        'code',
        'discount_type',
        'discount_value',
        'is_active',
        'usage_count',
    ];

    protected $casts = [
        'discount_value' => 'decimal:2',
        'is_active' => 'boolean',
        'usage_count' => 'integer',
    ];

    public function usages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isPercentage(): bool
    {
        return $this->discount_type === 'percentage';
    }

    public function discountFor(float $amount): float
    {
        $amount = max(0, $amount);

        $discount = $this->isPercentage()
            ? $amount * ((float) $this->discount_value / 100)
            : (float) $this->discount_value;

        return round(min($discount, $amount), 2);
    }

    public function discountLabel(): string
    {
        if ($this->isPercentage()) {
            return rtrim(rtrim(number_format((float) $this->discount_value, 2, '.', ''), '0'), '.').'%';
        }

        return '$'.number_format((float) $this->discount_value, 2).' MXN';
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->discount_type] ?? $this->discount_type;
    }
}
