<?php

namespace App\Http\Controllers;

use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\Setting;
use App\Services\MercadoPagoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CheckoutController extends Controller
{
    /**
     * Muestra el formulario de checkout.
     */
    public function index()
    {
        if (! Setting::bool('online_payments_enabled')) {
            return redirect()->route('landing.products');
        }

        return Inertia::render('Checkout/Index', [
            'mercadoPagoConfigured' => app(MercadoPagoService::class)->isConfigured(),
            'gatewayEnabled' => Setting::bool('payment_gateway_enabled', true),
        ]);
    }

    /**
     * Registra el pedido y genera la preferencia de pago de Mercado Pago.
     */
    public function store(Request $request, MercadoPagoService $mercadoPago)
    {
        if (! Setting::bool('online_payments_enabled')) {
            abort(403, 'Los pagos en línea no están habilitados.');
        }

        $gatewayEnabled = Setting::bool('payment_gateway_enabled', true);

        if ($gatewayEnabled && ! $mercadoPago->isConfigured()) {
            throw ValidationException::withMessages([
                'payment' => 'La pasarela de pago aún no está configurada. Agrega MERCADOPAGO_ACCESS_TOKEN en el archivo .env.',
            ]);
        }

        $data = $request->validate([
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'required|string|max:30',
            'customer_email' => 'nullable|email|max:255',
            'street' => 'required|string|max:255',
            'exterior_number' => 'required|string|max:50',
            'interior_number' => 'nullable|string|max:50',
            'colonia' => 'required|string|max:255',
            'postal_code' => 'required|string|max:10',
            'city' => 'required|string|max:255',
            'state' => 'required|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:100',
        ]);

        $requestedItems = collect($data['items'])->keyBy('id');
        $products = Product::whereIn('id', $requestedItems->keys())
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $orderItems = [];
        $subtotal = 0;

        foreach ($requestedItems as $productId => $item) {
            $product = $products->get($productId);

            if (! $product) {
                throw ValidationException::withMessages([
                    'items' => 'Uno de los productos de tu carrito ya no está disponible.',
                ]);
            }

            if ($product->stock_quantity < $item['quantity']) {
                throw ValidationException::withMessages([
                    'items' => "No hay suficiente stock de \"{$product->name}\". Disponibles: {$product->stock_quantity}.",
                ]);
            }

            $unitPrice = (float) $product->sale_price;
            $subtotal += $unitPrice * $item['quantity'];

            $orderItems[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'image_url' => $product->getFirstMediaUrl('product_images') ?: null,
                'unit_price' => $unitPrice,
                'quantity' => $item['quantity'],
            ];
        }

        $folio = OnlineOrder::generateFolio();

        $order = DB::transaction(function () use ($data, $orderItems, $subtotal, $folio) {
            $order = OnlineOrder::create([
                'folio' => $folio,
                'reference' => (string) Str::uuid(),
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'customer_email' => $data['customer_email'] ?? null,
                'shipping_address' => [
                    'street' => $data['street'],
                    'exterior_number' => $data['exterior_number'],
                    'interior_number' => $data['interior_number'] ?? null,
                    'colonia' => $data['colonia'],
                    'postal_code' => $data['postal_code'],
                    'city' => $data['city'],
                    'state' => $data['state'],
                ],
                'notes' => $data['notes'] ?? null,
                'subtotal' => $subtotal,
                'shipping_cost' => 0,
                'total' => $subtotal,
                'status' => 'pending',
                'payment_method' => 'mercadopago',
            ]);

            $order->items()->createMany($orderItems);

            return $order;
        });

        if (! $gatewayEnabled) {
            $order->update([
                'is_test' => true,
                'payment_method' => 'development',
            ]);

            $mercadoPago->applyPaymentStatus($order, [
                'id' => 'DEV-'.$order->reference,
                'status' => 'approved',
                'external_reference' => $order->reference,
            ]);

            $order->update(['mp_payment_id' => null]);

            return redirect()->route('checkout.result', ['reference' => $order->folio ?: $order->reference]);
        }

        try {
            $preference = $mercadoPago->createPreference($order);
        } catch (\Throwable $e) {
            $order->update(['status' => 'failed']);

            throw ValidationException::withMessages([
                'payment' => $e->getMessage(),
            ]);
        }

        $order->update(['mp_preference_id' => $preference['id']]);

        return Inertia::location($preference['init_point']);
    }

    /**
     * Página de resultado a la que Mercado Pago redirige al comprador.
     */
    public function result(Request $request, string $reference, MercadoPagoService $mercadoPago)
    {
        $order = OnlineOrder::with('items')
            ->where('folio', $reference)
            ->orWhere('reference', $reference)
            ->firstOrFail();

        $paymentId = $request->input('payment_id') ?? $request->input('collection_id');

        if ($paymentId && $mercadoPago->isConfigured()) {
            $payment = $mercadoPago->getPayment($paymentId);

            if ($payment && ($payment['external_reference'] ?? null) === $order->reference) {
                $mercadoPago->applyPaymentStatus($order, $payment);
                $order->refresh();
            }
        }

        return Inertia::render('Checkout/Result', [
            'order' => $this->orderPayload($order),
        ]);
    }

    private function orderPayload(OnlineOrder $order): array
    {
        return [
            'folio' => $order->folio,
            'reference' => $order->reference,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'customer_email' => $order->customer_email,
            'shipping_address' => $order->shipping_address,
            'notes' => $order->notes,
            'subtotal' => (float) $order->subtotal,
            'shipping_cost' => (float) $order->shipping_cost,
            'total' => (float) $order->total,
            'status' => $order->status,
            'is_test' => (bool) $order->is_test,
            'fulfillment_status' => $order->fulfillment_status,
            'fulfillment_status_label' => $order->fulfillmentStatusLabel(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'name' => $item->name,
                'sku' => $item->sku,
                'image_url' => $item->image_url,
                'unit_price' => (float) $item->unit_price,
                'quantity' => $item->quantity,
            ])->values(),
        ];
    }
}
