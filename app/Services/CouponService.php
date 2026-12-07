<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\OnlineOrder;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CouponService
{
    public const MAX_PER_SALE_OPTIONS = [1, 2, 3];

    public function maxPerSale(): int
    {
        $value = (int) Setting::get('max_coupons_per_sale', 1);

        return in_array($value, self::MAX_PER_SALE_OPTIONS, true) ? $value : 1;
    }

    /**
     * Aplica los cupones de forma secuencial sobre el subtotal restante.
     *
     * @return array{coupons: array<int, array>, discount_total: float, total: float}
     */
    public function applyToSubtotal(array $codes, float $subtotal): array
    {
        $subtotal = round(max(0, $subtotal), 2);

        $codes = collect($codes)
            ->map(fn ($code) => Coupon::normalizeCode((string) $code))
            ->filter()
            ->unique()
            ->values();

        if ($codes->isEmpty()) {
            return ['coupons' => [], 'discount_total' => 0.0, 'total' => $subtotal];
        }

        $max = $this->maxPerSale();

        if ($codes->count() > $max) {
            throw ValidationException::withMessages([
                'coupons' => 'Solo puedes aplicar '.$max.' cupón'.($max === 1 ? '' : 'es').' por venta.',
            ]);
        }

        /** @var Collection<string, Coupon> $coupons */
        $coupons = Coupon::query()->whereIn('code', $codes)->get()->keyBy('code');
        $remaining = $subtotal;
        $applied = [];

        foreach ($codes as $code) {
            $coupon = $coupons->get($code);

            if (! $coupon || ! $coupon->is_active) {
                throw ValidationException::withMessages([
                    'coupons' => 'El cupón "'.$code.'" no existe o está desactivado.',
                ]);
            }

            $discount = $coupon->discountFor($remaining);
            $remaining = round(max(0, $remaining - $discount), 2);

            $applied[] = [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'discount_type' => $coupon->discount_type,
                'discount_value' => (float) $coupon->discount_value,
                'discount' => $discount,
                'label' => $coupon->discountLabel(),
            ];
        }

        return [
            'coupons' => $applied,
            'discount_total' => round($subtotal - $remaining, 2),
            'total' => $remaining,
        ];
    }

    /**
     * Registra el uso de los cupones cuando el pedido queda pagado.
     */
    public function recordUsages(OnlineOrder $order): void
    {
        if (! $order->coupons || $order->coupons_applied_at) {
            return;
        }

        foreach ($order->coupons as $couponData) {
            $couponId = $couponData['id'] ?? null;

            if (! $couponId) {
                continue;
            }

            $usage = CouponUsage::query()->firstOrCreate(
                [
                    'coupon_id' => $couponId,
                    'online_order_id' => $order->id,
                ],
                [
                    'folio' => $order->folio ?: $order->reference,
                    'discount_amount' => (float) ($couponData['discount'] ?? 0),
                ]
            );

            if ($usage->wasRecentlyCreated) {
                Coupon::query()->whereKey($couponId)->increment('usage_count');
            }
        }

        $order->update(['coupons_applied_at' => now()]);
    }
}
