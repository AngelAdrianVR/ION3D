<?php

namespace App\Http\Controllers;

use App\Models\MpTestCard;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\Setting;
use App\Services\CouponService;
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
    public function index(CouponService $couponService)
    {
        if (! Setting::bool('online_payments_enabled')) {
            return redirect()->route('landing.products');
        }

        $mercadoPagoService = app(MercadoPagoService::class);
        $sandbox = $mercadoPagoService->isSandbox();
        $testCardsEnabled = $sandbox && Setting::bool('mp_test_cards_enabled');
        $gatewayEnabled = Setting::bool('payment_gateway_enabled', true);

        return Inertia::render('Checkout/Index', [
            'mercadoPagoConfigured' => $mercadoPagoService->isConfigured(),
            'configurationError' => $gatewayEnabled ? $mercadoPagoService->configurationError() : null,
            'gatewayEnabled' => $gatewayEnabled,
            'sandbox' => $sandbox,
            'minimumAmount' => MercadoPagoService::MINIMUM_AMOUNT,
            'maxCoupons' => $couponService->maxPerSale(),
            'testCardsEnabled' => $testCardsEnabled,
            'testCards' => $testCardsEnabled
                ? MpTestCard::query()
                    ->active()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                    ->map(fn (MpTestCard $card) => $card->toCheckoutPayload())
                    ->values()
                : [],
        ]);
    }

    /**
     * Registra el pedido y procesa el pago.
     *
     * En sandbox se usa Checkout API (tarjeta, OXXO y transferencia) para que
     * las tarjetas de prueba puedan llenar el formulario. En producción se
     * delega a Checkout Pro, donde Mercado Pago captura la tarjeta y gestiona
     * las tarjetas guardadas con su propia verificación.
     */
    public function store(Request $request, MercadoPagoService $mercadoPago)
    {
        if (! Setting::bool('online_payments_enabled')) {
            abort(403, 'Los pagos en línea no están habilitados.');
        }

        $gatewayEnabled = Setting::bool('payment_gateway_enabled', true);
        $sandbox = $mercadoPago->isSandbox();

        if ($gatewayEnabled) {
            if ($configurationError = $mercadoPago->configurationError()) {
                throw ValidationException::withMessages(['payment' => $configurationError]);
            }

            if (! $mercadoPago->isConfigured()) {
                throw ValidationException::withMessages([
                    'payment' => 'La pasarela de pago aún no está configurada. Agrega las credenciales en Configuración → developers → Pasarela de pago.',
                ]);
            }
        }

        $rules = [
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
            'coupons' => 'nullable|array|max:3',
            'coupons.*' => 'nullable|string|max:50',
        ];

        if ($gatewayEnabled && $sandbox) {
            $rules['payment_method'] = 'required|in:card,oxxo,transfer';
            $rules['customer_email'] = 'required|email|max:255';
        }

        $data = $request->validate($rules);

        $card = null;

        if ($gatewayEnabled && $sandbox && $data['payment_method'] === 'card') {
            $card = $request->validate([
                'card_number' => ['required', 'string', 'regex:/^[0-9\s\-]{13,23}$/'],
                'card_holder' => 'required|string|max:80',
                'card_expiration_month' => 'required|integer|between:1,12',
                'card_expiration_year' => 'required|integer|between:0,2100',
                'card_security_code' => ['required', 'string', 'regex:/^[0-9]{3,4}$/'],
                'card_type' => 'required|in:credit,debit',
                'installments' => 'nullable|integer|between:1,12',
            ]);

            $card['card_number'] = preg_replace('/\D+/', '', $card['card_number']);
            $card['security_code'] = $card['card_security_code'];
            $card['expiration_month'] = (int) $card['card_expiration_month'];
            $card['expiration_year'] = (int) $card['card_expiration_year'] < 100
                ? 2000 + (int) $card['card_expiration_year']
                : (int) $card['card_expiration_year'];
            $card['installments'] = (int) ($card['installments'] ?? 1);

            if ($mercadoPago->brandFromNumber($card['card_number']) === null) {
                throw ValidationException::withMessages([
                    'card_number' => 'La marca de la tarjeta no está soportada. Usa Visa, Mastercard o American Express.',
                ]);
            }
        }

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

        $subtotal = round($subtotal, 2);
        $couponResult = app(CouponService::class)->applyToSubtotal($data['coupons'] ?? [], $subtotal);
        $discountTotal = $couponResult['discount_total'];
        $total = $couponResult['total'];

        if ($gatewayEnabled && $total < MercadoPagoService::MINIMUM_AMOUNT) {
            throw ValidationException::withMessages([
                'payment' => 'El monto mínimo para pagar en línea es de $5.00 MXN (mínimo de Mercado Pago). Agrega más productos o ajusta el descuento.',
            ]);
        }

        $folio = OnlineOrder::generateFolio();

        $order = DB::transaction(function () use ($data, $orderItems, $subtotal, $discountTotal, $total, $couponResult, $folio, $sandbox, $gatewayEnabled) {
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
                'discount_total' => $discountTotal,
                'coupons' => $couponResult['coupons'] ?: null,
                'shipping_cost' => 0,
                'total' => $total,
                'status' => 'pending',
                'payment_method' => $sandbox && $gatewayEnabled ? ($data['payment_method'] ?? 'mercadopago') : 'mercadopago',
                'is_test' => $sandbox && $gatewayEnabled,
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

        if ($sandbox) {
            try {
                $payment = match ($data['payment_method']) {
                    'card' => $mercadoPago->createCardPayment($order, $card, $card['installments']),
                    'oxxo' => $mercadoPago->createOxxoPayment($order),
                    'transfer' => $mercadoPago->createTransferPayment($order),
                };
            } catch (\Throwable $e) {
                $order->update([
                    'status' => 'failed',
                    'mp_payment_status_detail' => $e->getMessage(),
                ]);

                throw ValidationException::withMessages(['payment' => $e->getMessage()]);
            }

            $order->update([
                'payment_method' => $data['payment_method'],
                'mp_payment_method_id' => $payment['payment_method_id'] ?? null,
                'mp_payment_status_detail' => $payment['status_detail'] ?? null,
                'mp_ticket_url' => $payment['transaction_details']['external_resource_url'] ?? null,
                'mp_barcode' => $payment['transaction_details']['barcode']['content'] ?? null,
            ]);

            $mercadoPago->applyPaymentStatus($order, $payment);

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
     * Página de resultado a la que el comprador regresa después del pago.
     */
    public function result(Request $request, string $reference, MercadoPagoService $mercadoPago)
    {
        $order = OnlineOrder::with('items')
            ->where('folio', $reference)
            ->orWhere('reference', $reference)
            ->firstOrFail();

        $paymentId = $request->input('payment_id') ?? $request->input('collection_id');

        if (! $paymentId && $order->mp_payment_id && $order->status === 'pending') {
            $paymentId = $order->mp_payment_id;
        }

        if ($paymentId && $mercadoPago->isConfigured()) {
            $payment = $mercadoPago->getPayment($paymentId);

            if ($payment && ($payment['external_reference'] ?? null) === $order->reference) {
                $order->update([
                    'mp_payment_status_detail' => $payment['status_detail'] ?? $order->mp_payment_status_detail,
                    'mp_ticket_url' => $payment['transaction_details']['external_resource_url'] ?? $order->mp_ticket_url,
                ]);

                $mercadoPago->applyPaymentStatus($order, $payment);
                $order->refresh();
            }
        }

        return Inertia::render('Checkout/Result', [
            'order' => $this->orderPayload($order),
        ]);
    }

    /**
     * Valida cupones desde el checkout y devuelve el descuento calculado.
     */
    public function validateCoupons(Request $request, CouponService $couponService)
    {
        $data = $request->validate([
            'codes' => 'array|max:3',
            'codes.*' => 'string|max:50',
            'subtotal' => 'required|numeric|min:0',
        ], [
            'codes.max' => 'Solo puedes aplicar hasta 3 cupones por venta.',
            'subtotal.required' => 'No se pudo calcular el subtotal.',
        ]);

        try {
            $result = $couponService->applyToSubtotal($data['codes'] ?? [], (float) $data['subtotal']);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
            ], 422);
        }

        $minimumError = $result['total'] < MercadoPagoService::MINIMUM_AMOUNT
            ? 'El total con descuento no puede ser menor a $5.00 MXN (mínimo de Mercado Pago) para pagar en línea.'
            : null;

        return response()->json([
            'coupons' => $result['coupons'],
            'discount_total' => $result['discount_total'],
            'total' => $result['total'],
            'minimum_error' => $minimumError,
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
            'discount_total' => (float) $order->discount_total,
            'coupons' => $order->coupons ?? [],
            'shipping_cost' => (float) $order->shipping_cost,
            'total' => (float) $order->total,
            'status' => $order->status,
            'is_test' => (bool) $order->is_test,
            'payment_method' => $order->payment_method,
            'mp_payment_method_id' => $order->mp_payment_method_id,
            'mp_payment_status_detail' => $order->mp_payment_status_detail,
            'mp_ticket_url' => $order->mp_ticket_url,
            'mp_barcode' => $order->mp_barcode,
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
