<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OnlineOrder extends Model
{
    public const FULFILLMENT_STATUSES = [
        'payment_received' => 'Pago recibido',
        'in_process' => 'En proceso',
        'ready' => 'Producto listo',
        'shipped' => 'Enviado',
        'delivered' => 'Entregado',
    ];

    public const FULFILLMENT_TIMESTAMPS = [
        'payment_received' => 'payment_received_at',
        'in_process' => 'in_process_at',
        'ready' => 'ready_at',
        'shipped' => 'shipped_at',
        'delivered' => 'delivered_at',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'shipping_address' => 'array',
        'coupons' => 'array',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'total' => 'decimal:2',
        'paid_at' => 'datetime',
        'stock_decremented_at' => 'datetime',
        'coupons_applied_at' => 'datetime',
        'is_test' => 'boolean',
        'payment_received_at' => 'datetime',
        'in_process_at' => 'datetime',
        'ready_at' => 'datetime',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'status_updated_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OnlineOrderItem::class);
    }

    public function couponUsages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }

    public function statusUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_updated_by');
    }

    public static function generateFolio(): string
    {
        do {
            $folio = (string) random_int(10000, 99999);
        } while (static::query()->where('folio', $folio)->exists());

        return $folio;
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function fulfillmentStatusLabel(): ?string
    {
        return self::FULFILLMENT_STATUSES[$this->fulfillment_status] ?? null;
    }
}
