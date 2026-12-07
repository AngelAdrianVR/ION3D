<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\Setting;
use App\Services\CouponService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CouponController extends Controller
{
    public function index(Request $request, CouponService $couponService)
    {
        $this->ensureAccess($request);

        $coupons = Coupon::query()
            ->with(['usages' => fn ($query) => $query
                ->with(['order.items'])
                ->orderByDesc('created_at'),
            ])
            ->orderByDesc('id')
            ->get()
            ->map(fn (Coupon $coupon) => [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'discount_type' => $coupon->discount_type,
                'discount_type_label' => $coupon->typeLabel(),
                'discount_value' => (float) $coupon->discount_value,
                'discount_label' => $coupon->discountLabel(),
                'is_active' => (bool) $coupon->is_active,
                'usage_count' => (int) $coupon->usage_count,
                'usages' => $coupon->usages->map(fn ($usage) => [
                    'id' => $usage->id,
                    'folio' => $usage->folio,
                    'discount_amount' => (float) $usage->discount_amount,
                    'created_at' => $usage->created_at?->toIso8601String(),
                    'order' => $usage->order ? [
                        'id' => $usage->order->id,
                        'folio' => $usage->order->folio,
                        'customer_name' => $usage->order->customer_name,
                        'subtotal' => (float) $usage->order->subtotal,
                        'discount_total' => (float) $usage->order->discount_total,
                        'total' => (float) $usage->order->total,
                        'paid_at' => $usage->order->paid_at?->toIso8601String(),
                        'items' => $usage->order->items->map(fn ($item) => [
                            'id' => $item->id,
                            'name' => $item->name,
                            'image_url' => $item->image_url,
                            'unit_price' => (float) $item->unit_price,
                            'quantity' => (int) $item->quantity,
                        ])->values(),
                    ] : null,
                ])->values(),
            ]);

        return Inertia::render('Coupons/Index', [
            'coupons' => $coupons,
            'types' => Coupon::TYPES,
            'settings' => [
                'max_coupons_per_sale' => $couponService->maxPerSale(),
                'max_options' => CouponService::MAX_PER_SALE_OPTIONS,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureAccess($request);

        $data = $this->validated($request);

        Coupon::create($data);

        return back()->with('success', 'Cupón creado correctamente.');
    }

    public function update(Request $request, Coupon $coupon)
    {
        $this->ensureAccess($request);

        $data = $this->validated($request, $coupon);

        $coupon->update($data);

        return back()->with('success', 'Cupón actualizado correctamente.');
    }

    public function toggle(Request $request, Coupon $coupon)
    {
        $this->ensureAccess($request);

        $coupon->update(['is_active' => ! $coupon->is_active]);

        return back()->with(
            'success',
            $coupon->is_active ? 'Cupón activado correctamente.' : 'Cupón desactivado correctamente.'
        );
    }

    public function destroy(Request $request, Coupon $coupon)
    {
        $this->ensureAccess($request);

        if ($coupon->usages()->exists()) {
            return back()->withErrors([
                'coupon' => 'No se puede eliminar un cupón con usos registrados. Puedes desactivarlo.',
            ]);
        }

        $coupon->delete();

        return back()->with('success', 'Cupón eliminado correctamente.');
    }

    public function updateSettings(Request $request)
    {
        $this->ensureAccess($request);

        $data = $request->validate([
            'max_coupons_per_sale' => ['required', 'integer', Rule::in(CouponService::MAX_PER_SALE_OPTIONS)],
        ], [
            'max_coupons_per_sale.required' => 'Selecciona cuántos cupones se permiten por venta.',
            'max_coupons_per_sale.in' => 'Solo se permiten 1, 2 o 3 cupones por venta.',
        ]);

        Setting::set('max_coupons_per_sale', (int) $data['max_coupons_per_sale']);

        return back()->with('success', 'Configuración de cupones actualizada.');
    }

    private function validated(Request $request, ?Coupon $coupon = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'discount_type' => ['required', Rule::in(array_keys(Coupon::TYPES))],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'code.required' => 'El código del cupón es obligatorio.',
            'code.max' => 'El código no puede tener más de 50 caracteres.',
            'discount_type.required' => 'Selecciona el tipo de descuento.',
            'discount_type.in' => 'El tipo de descuento no es válido.',
            'discount_value.required' => 'Indica el valor del descuento.',
            'discount_value.numeric' => 'El valor del descuento debe ser numérico.',
            'discount_value.min' => 'El descuento debe ser mayor a cero.',
        ]);

        $code = Coupon::normalizeCode($data['code']);

        $duplicate = Coupon::query()
            ->where('code', $code)
            ->when($coupon, fn ($query) => $query->whereKeyNot($coupon->getKey()))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'code' => 'Ya existe un cupón con ese código.',
            ]);
        }

        if ($data['discount_type'] === 'percentage' && (float) $data['discount_value'] > 100) {
            throw ValidationException::withMessages([
                'discount_value' => 'El porcentaje de descuento no puede ser mayor a 100%.',
            ]);
        }

        return [
            'code' => $code,
            'discount_type' => $data['discount_type'],
            'discount_value' => round((float) $data['discount_value'], 2),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    private function ensureAccess(Request $request): void
    {
        abort_unless($request->user()?->can('orders.index'), 403);
    }
}
