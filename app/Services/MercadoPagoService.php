<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\OnlineOrder;
use App\Models\OnlineOrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\NewOnlineOrderNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;

class MercadoPagoService
{
    private const BASE_URL = 'https://api.mercadopago.com';

    public const MINIMUM_AMOUNT = 5.0; // Límite de Mercado Pago para MXN; montos menores se rechazan.

    /**
     * Traducciones de los errores más comunes de Mercado Pago.
     */
    private const ERROR_TRANSLATIONS = [
        'transaction_amount' => 'El monto del pago no es válido. Mercado Pago requiere un monto mínimo de $5.00 MXN.',
        'invalid users involved' => 'El correo del comprador no es válido para pagos de prueba. Usa un correo del entorno de pruebas.',
        'rejected_by_issuer' => 'El emisor de la tarjeta rechazó el pago. Prueba con otra tarjeta o usa otro método de pago.',
        'insufficient_amount' => 'La tarjeta no tiene fondos suficientes. Prueba con otra tarjeta.',
        'processing_error' => 'Mercado Pago no pudo procesar el pago. Intenta de nuevo o usa otro método de pago.',
        'invalid security_code_length' => 'El CVV no tiene la longitud correcta para esta tarjeta.',
        'card token not found' => 'La tarjeta no pudo validarse. Vuelve a intentarlo.',
        'invalid card_number' => 'El número de tarjeta no es válido.',
        'invalid expiration' => 'La fecha de vencimiento de la tarjeta no es válida.',
        'not_result_by_params' => 'No se pudo procesar el pago con los datos proporcionados.',
        'invalid payment_method_id' => 'El método de pago seleccionado no está disponible.',
        'internal_error' => 'Mercado Pago tuvo un problema temporal y no pudo procesar la operación. Intenta de nuevo en unos minutos o usa otro método de pago.',
        'unauthorized use of live credentials' => 'Mercado Pago rechazó la operación con credenciales live. Verifica que el Access Token sea del selector Prueba y corresponda a la misma aplicación que la Public Key. No cambies APP_USR- por TEST-: modificar el prefijo no convierte el token y puede invalidarlo.',
        'invalid access token' => 'El Access Token de Mercado Pago no es válido. Vuelve a copiarlo completo desde Integraciones (selector Prueba o Producción) sin modificar el prefijo.',
        'access is unauthorized' => 'El Access Token de Mercado Pago no es válido. Vuelve a copiarlo completo desde Integraciones (selector Prueba o Producción) sin modificar el prefijo.',
    ];

    /**
     * Credenciales y modo de la pasarela tomados siempre de la base de datos
     * (configurados desde Configuración → developers → Pasarela de pago).
     */
    public function accessToken(): ?string
    {
        return Setting::getEncrypted('mp_access_token');
    }

    public function publicKey(): ?string
    {
        return Setting::getEncrypted('mp_public_key');
    }

    public function isSandbox(): bool
    {
        return Setting::bool('mp_sandbox', true);
    }

    public function isConfigured(): bool
    {
        return filled($this->accessToken());
    }

    /**
     * Evita mezclar credenciales de prueba con el modo producción y viceversa.
     */
    public function configurationError(): ?string
    {
        $token = (string) $this->accessToken();

        if ($token === '') {
            return 'Configura el Access Token de Mercado Pago en Configuración → developers → Pasarela de pago.';
        }

        $isLegacyTestToken = str_starts_with($token, 'TEST-');

        if (! $this->isSandbox()) {
            if ($isLegacyTestToken || $this->usesTestAccount()) {
                return 'El modo producción requiere un Access Token de producción. Las credenciales configuradas pertenecen a una cuenta de prueba y no pueden cobrar pagos reales: activa el sandbox para seguir probando o usa las credenciales de la cuenta real.';
            }

            return null;
        }

        if ($isLegacyTestToken) {
            return filled($this->publicKey())
                ? null
                : 'El sandbox requiere también la Public Key de prueba para tokenizar la tarjeta. Configúrala en la misma aplicación que el Access Token.';
        }

        if (! $this->usesTestAccount()) {
            return 'El modo sandbox requiere un Access Token de prueba. En Integraciones → selector Prueba copia el token completo; también empieza con APP_USR-, así que no cambies el prefijo.';
        }

        if (! filled($this->publicKey())) {
            return 'El sandbox requiere también la Public Key de prueba para tokenizar la tarjeta. Configúrala en la misma aplicación que el Access Token.';
        }

        return null;
    }

    /**
     * Indica si el Access Token corresponde al entorno de prueba.
     *
     * Las credenciales de prueba antiguas usan el prefijo TEST-. Las que
     * Mercado Pago genera hoy en el entorno Prueba también empiezan con
     * APP_USR-, por lo que se confirman consultando la cuenta asociada.
     */
    public function hasTestCredentials(): bool
    {
        $token = (string) $this->accessToken();

        if ($token === '') {
            return false;
        }

        return str_starts_with($token, 'TEST-') || $this->usesTestAccount();
    }

    /**
     * Diagnóstico de las credenciales guardadas para el panel de desarrollador.
     *
     * @return array{ok: bool, message: string, live_mode: ?bool, sandbox: bool, account: ?array}
     */
    public function inspectCredentials(): array
    {
        $token = (string) $this->accessToken();

        if ($token === '') {
            return $this->credentialReport(false, 'Configura el Access Token de Mercado Pago.');
        }

        try {
            $response = Http::withToken($token)->acceptJson()->timeout(15)->get(self::BASE_URL.'/users/me');
        } catch (\Throwable $e) {
            return $this->credentialReport(false, 'No se pudo conectar con Mercado Pago: '.$e->getMessage());
        }

        if (in_array($response->status(), [401, 403], true)) {
            return $this->credentialReport(false, 'El Access Token no es válido. Cópialo completo desde Integraciones (selector Prueba o Producción) sin modificar el prefijo.');
        }

        $account = $response->successful() && is_array($response->json()) ? $response->json() : null;

        if (! $account) {
            return $this->credentialReport(false, 'Mercado Pago no devolvió los datos de la cuenta (HTTP '.$response->status().').');
        }

        $isTestAccount = $this->accountIsTest($account);

        if ($this->isSandbox() && $isTestAccount && ! filled($this->publicKey())) {
            return $this->credentialReport(
                false,
                'El Access Token es de prueba, pero falta la Public Key de prueba para tokenizar tarjetas.',
                null,
                $account
            );
        }

        $ok = $this->isSandbox() ? $isTestAccount : ! $isTestAccount;

        return $this->credentialReport(
            $ok,
            $ok
                ? ($isTestAccount
                    ? 'Credenciales de prueba válidas.'
                    : 'Credenciales de producción válidas.')
                : ($isTestAccount
                    ? 'La cuenta del token es de prueba, pero el sandbox está desactivado. Activa el sandbox para probar.'
                    : 'La cuenta del token es de producción, pero el sandbox está activado. Copia el Access Token de la cuenta de prueba desde Integraciones.'),
            null,
            $account
        );
    }

    /**
     * Detecta si el Access Token pertenece a una cuenta de prueba de Mercado Pago.
     * El resultado se cachea para no consultar la API en cada request.
     */
    public function usesTestAccount(): bool
    {
        $token = (string) $this->accessToken();

        if ($token === '') {
            return false;
        }

        $cacheKey = 'mp-account-'.sha1($token);
        $account = Cache::get($cacheKey);

        if (! is_array($account) || $account === []) {
            try {
                $response = Http::withToken($token)->acceptJson()->timeout(10)->get(self::BASE_URL.'/users/me');
                $account = $response->successful() && is_array($response->json()) ? $response->json() : [];
            } catch (\Throwable $e) {
                Log::warning('No se pudo verificar la cuenta de Mercado Pago: '.$e->getMessage());
                $account = [];
            }

            if ($account !== []) {
                Cache::put($cacheKey, $account, now()->addMinutes(10));
            }
        }

        if (! is_array($account) || $account === []) {
            return false;
        }

        return $this->accountIsTest($account);
    }

    private function accountIsTest(array $account): bool
    {
        $nickname = strtoupper((string) ($account['nickname'] ?? ''));
        $email = strtolower((string) ($account['email'] ?? ''));
        $tags = array_map('strtolower', array_map('strval', (array) ($account['tags'] ?? [])));

        return str_starts_with($nickname, 'TESTUSER')
            || str_ends_with($email, '@testuser.com')
            || in_array('test_user', $tags, true);
    }

    private function credentialReport(bool $ok, string $message, ?bool $liveMode = null, ?array $account = null): array
    {
        return [
            'ok' => $ok,
            'message' => $message,
            'live_mode' => $liveMode,
            'sandbox' => $this->isSandbox(),
            'account' => $account ? [
                'id' => $account['id'] ?? null,
                'nickname' => $account['nickname'] ?? null,
                'email' => $account['email'] ?? null,
                'site_id' => $account['site_id'] ?? null,
                'is_test' => $this->accountIsTest($account),
            ] : null,
        ];
    }

    /**
     * Indica si la APP_URL es pública como para recibir webhooks.
     */
    public function canReceiveWebhooks(): bool
    {
        $appUrl = (string) config('app.url');
        $host = parse_url($appUrl, PHP_URL_HOST);

        if (! $host) {
            return false;
        }

        return ! in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true);
    }

    /**
     * Crea una preferencia de pago (Checkout Pro).
     *
     * @return array{id: ?string, init_point: string}
     */
    public function createPreference(OnlineOrder $order): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Mercado Pago no está configurado: agrega las credenciales desde Configuración → developers → Pasarela de pago.');
        }

        $order->loadMissing('items');

        $payer = array_filter([
            'name' => $order->customer_name,
            'email' => $order->customer_email,
        ]);

        $checkoutReference = $order->folio ?: $order->reference;

        // Con descuentos se envía un solo ítem por el total final para que
        // Mercado Pago cobre exactamente el monto con cupones aplicados.
        $payloadItems = (float) $order->discount_total > 0
            ? [[
                'id' => (string) $order->reference,
                'title' => 'Pedido '.$checkoutReference,
                'description' => 'Pedido NODO 3D con descuento aplicado',
                'quantity' => 1,
                'unit_price' => (float) $order->total,
                'currency_id' => 'MXN',
            ]]
            : $order->items->map(function (OnlineOrderItem $item) {
                $data = [
                    'id' => (string) ($item->product_id ?? $item->id),
                    'title' => $item->name,
                    'quantity' => (int) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'currency_id' => 'MXN',
                ];

                if ($item->image_url) {
                    $data['picture_url'] = $item->image_url;
                }

                return $data;
            })->values()->all();

        $payload = [
            'items' => $payloadItems,
            'back_urls' => [
                'success' => route('checkout.result', ['reference' => $checkoutReference]),
                'failure' => route('checkout.result', ['reference' => $checkoutReference]),
                'pending' => route('checkout.result', ['reference' => $checkoutReference]),
            ],
            'external_reference' => $order->reference,
            'statement_descriptor' => 'NODO 3D',
        ];

        // Mercado Pago exige una URL pública para las notificaciones. En local
        // se omite y el estado se sincroniza al volver a la página de resultado.
        if ($this->canReceiveWebhooks()) {
            $payload['notification_url'] = route('mercadopago.webhook');
        }

        // Mercado Pago solo permite auto_return con URLs públicas HTTPS.
        if (str_starts_with((string) config('app.url'), 'https')) {
            $payload['auto_return'] = 'approved';
        }

        if ($payer) {
            $payload['payer'] = $payer;
        }

        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(30)
            ->post(self::BASE_URL.'/checkout/preferences', $payload);

        if ($response->failed()) {
            $message = $response->json('message') ?? $response->body() ?? 'Error desconocido';

            throw new RuntimeException('Mercado Pago rechazó la solicitud: '.$message);
        }

        $data = $response->json();
        $initPoint = $this->isSandbox()
            ? ($data['sandbox_init_point'] ?? $data['init_point'] ?? null)
            : ($data['init_point'] ?? null);

        if (! $initPoint) {
            throw new RuntimeException('Mercado Pago no devolvió una URL de pago.');
        }

        return [
            'id' => $data['id'] ?? null,
            'init_point' => $initPoint,
        ];
    }

    /**
     * Consulta un pago legacy (Checkout Pro) en la API de Mercado Pago.
     */
    public function getPayment(string|int $paymentId): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $paymentId = (string) $paymentId;

        if (str_starts_with($paymentId, 'ORD')) {
            return $this->getOrder($paymentId);
        }

        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(30)
            ->get(self::BASE_URL.'/v1/payments/'.$paymentId);

        return $response->successful() ? $response->json() : null;
    }

    /**
     * Consulta una orden de la Orders API y la normaliza al formato legacy.
     */
    public function getOrder(string|int $orderId): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(30)
            ->get(self::BASE_URL.'/v1/orders/'.$orderId);

        return $response->successful() && is_array($response->json())
            ? $this->normalizeOrder($response->json())
            : null;
    }

    /**
     * Crea una orden en la Orders API de Mercado Pago. Se usa para el flujo
     * sandbox de tarjeta, OXXO y transferencia.
     */
    public function createPayment(OnlineOrder $order, array $payload): array
    {
        $amount = number_format((float) $order->total, 2, '.', '');

        $paymentMethod = array_filter([
            'id' => $payload['payment_method_id'] ?? null,
            'type' => $payload['payment_type_id'] ?? null,
            'token' => $payload['token'] ?? null,
            'installments' => isset($payload['installments'])
                ? max(1, min(12, (int) $payload['installments']))
                : null,
        ], fn ($value) => $value !== null && $value !== '');

        $orderPayload = [
            'type' => 'online',
            'processing_mode' => 'automatic',
            'total_amount' => $amount,
            'description' => 'Pedido '.$order->folio,
            'external_reference' => $order->reference,
            'payer' => $payload['payer'] ?? $this->payerFor($order),
            'transactions' => [
                'payments' => [[
                    'amount' => $amount,
                    'payment_method' => $paymentMethod,
                ]],
            ],
        ];

        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(30)
            ->withHeaders(['X-Idempotency-Key' => (string) Str::uuid()])
            ->post(self::BASE_URL.'/v1/orders', $orderPayload);

        if ($response->failed()) {
            throw new RuntimeException($this->errorMessage($response, 'Mercado Pago rechazó el pago.'));
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new RuntimeException('Mercado Pago no devolvió la orden del pago.');
        }

        return $this->normalizeOrder($data);
    }

    public function createCardPayment(
        OnlineOrder $order,
        string $cardToken,
        string $paymentMethodId,
        int $installments = 1
    ): array {
        return $this->createPayment($order, [
            'token' => $cardToken,
            'installments' => max(1, min(12, $installments)),
            'payment_method_id' => $paymentMethodId,
            'payment_type_id' => in_array($paymentMethodId, ['debvisa', 'debmaster'], true)
                ? 'debit_card'
                : 'credit_card',
        ]);
    }

    public function createOxxoPayment(OnlineOrder $order): array
    {
        return $this->createPayment($order, [
            'payment_method_id' => 'oxxo',
            'payment_type_id' => 'ticket',
        ]);
    }

    public function createTransferPayment(OnlineOrder $order): array
    {
        return $this->createPayment($order, [
            'payment_method_id' => 'clabe',
            'payment_type_id' => 'bank_transfer',
            'payer' => array_merge($this->payerFor($order), [
                'identification' => ['type' => 'RFC', 'number' => 'XAXX010101000'],
            ]),
        ]);
    }

    /**
     * Convierte la respuesta de la Orders API al formato que consume la app.
     */
    private function normalizeOrder(array $order): array
    {
        $payment = $order['transactions']['payments'][0] ?? [];
        $paymentMethod = $payment['payment_method'] ?? [];
        $status = (string) ($payment['status'] ?? $order['status'] ?? '');
        $detail = (string) ($payment['status_detail'] ?? $order['status_detail'] ?? '');

        $legacyStatus = match ($status) {
            'processed' => 'approved',
            'action_required', 'in_process', 'created' => 'pending',
            'failed' => 'rejected',
            'canceled', 'cancelled' => 'cancelled',
            'refunded', 'partially_refunded' => 'refunded',
            default => $status,
        };

        return [
            'id' => $payment['id'] ?? null,
            'order_id' => $order['id'] ?? null,
            'status' => $legacyStatus,
            'status_detail' => $detail,
            'external_reference' => $order['external_reference'] ?? null,
            'payment_method_id' => $paymentMethod['id'] ?? null,
            'payment_type_id' => $paymentMethod['type'] ?? null,
            'transaction_amount' => $payment['amount'] ?? $order['total_amount'] ?? null,
            'transaction_details' => [
                'external_resource_url' => $paymentMethod['ticket_url'] ?? null,
                'barcode' => [
                    'content' => $paymentMethod['barcode_content'] ?? null,
                ],
            ],
            'date_created' => $order['created_date'] ?? null,
            'date_approved' => $legacyStatus === 'approved' ? ($order['last_updated_date'] ?? null) : null,
        ];
    }

    private function payerFor(OnlineOrder $order): array
    {
        $name = trim((string) $order->customer_name);
        $parts = preg_split('/\s+/', $name, 2) ?: [];
        $email = (string) $order->customer_email;

        // Mercado Pago rechaza correos reales en sandbox con "Invalid users
        // involved". Se usa un correo sintético del dominio de pruebas.
        if ($this->isSandbox() && ! str_ends_with(strtolower($email), '@testuser.com')) {
            $reference = preg_replace('/[^a-zA-Z0-9]/', '', (string) $order->reference);
            $email = 'comprador.'.strtolower(substr($reference, 0, 24)).'@testuser.com';
        }

        return array_filter([
            'email' => $email,
            'first_name' => $parts[0] ?? $name,
            'last_name' => $parts[1] ?? 'Cliente',
        ]);
    }

    private function errorMessage($response, string $fallback): string
    {
        $detail = (string) (
            $response->json('cause.0.description')
            ?? $response->json('errors.0.details.0')
            ?? $response->json('data.transactions.payments.0.status_detail')
            ?? $response->json('data.status_detail')
            ?? $response->json('message')
            ?? $response->body()
        );

        foreach (self::ERROR_TRANSLATIONS as $needle => $translation) {
            if (stripos($detail, $needle) !== false) {
                return $translation;
            }
        }

        Log::warning('Mercado Pago rechazó la operación: '.$detail);

        return $fallback.' No pudimos procesar el pago. Intenta de nuevo o usa otro método de pago.';
    }

    /**
     * Sincroniza el estado de la orden con la información del pago.
     */
    public function applyPaymentStatus(OnlineOrder $order, array $payment): void
    {
        $statusMap = [
            'approved' => 'paid',
            'pending' => 'pending',
            'in_process' => 'pending',
            'in_mediation' => 'pending',
            'authorized' => 'pending',
            'rejected' => 'failed',
            'cancelled' => 'failed',
            'refunded' => 'cancelled',
            'charged_back' => 'cancelled',
        ];

        $newStatus = $statusMap[$payment['status'] ?? ''] ?? $order->status;
        $becamePaid = false;

        DB::transaction(function () use ($order, $payment, $newStatus, &$becamePaid) {
            $lockedOrder = OnlineOrder::whereKey($order->id)->lockForUpdate()->first();

            if (! $lockedOrder) {
                return;
            }

            $wasPaid = $lockedOrder->status === 'paid';
            $updates = ['status' => $newStatus];

            if (isset($payment['id'])) {
                $updates['mp_payment_id'] = (string) $payment['id'];
            }

            if ($newStatus === 'paid') {
                if (! $lockedOrder->paid_at) {
                    $updates['paid_at'] = now();
                }

                if (! $lockedOrder->fulfillment_status) {
                    $updates['fulfillment_status'] = 'payment_received';
                    $updates['payment_received_at'] = now();
                    $updates['status_updated_at'] = now();
                }

                if (! $wasPaid) {
                    $becamePaid = true;
                }
            }

            $lockedOrder->update($updates);

            if ($newStatus === 'paid' && ! $lockedOrder->coupons_applied_at) {
                app(CouponService::class)->recordUsages($lockedOrder);
            }

            if ($newStatus !== 'paid' || $lockedOrder->stock_decremented_at) {
                return;
            }

            foreach ($lockedOrder->items as $item) {
                if (! $item->product_id) {
                    continue;
                }

                $product = Product::lockForUpdate()->find($item->product_id);

                if (! $product) {
                    continue;
                }

                $newStock = max(0, $product->stock_quantity - $item->quantity);
                $product->update(['stock_quantity' => $newStock]);

                InventoryMovement::create([
                    'product_id' => $product->id,
                    'user_id' => null,
                    'reference_type' => OnlineOrder::class,
                    'reference_id' => $lockedOrder->id,
                    'type' => 'Venta',
                    'quantity' => -$item->quantity,
                    'stock_after' => $newStock,
                    'description' => 'Venta en línea '.$lockedOrder->reference,
                ]);
            }

            $lockedOrder->update(['stock_decremented_at' => now()]);
        });

        $order->refresh();

        if ($becamePaid) {
            $this->notifyAdmins($order);
        }
    }

    private function notifyAdmins(OnlineOrder $order): void
    {
        try {
            $admins = User::role('Super admin')->get();

            if ($admins->isEmpty()) {
                $admins = User::permission('orders.index')->get();
            }

            if ($admins->isNotEmpty()) {
                Notification::sendNow($admins, new NewOnlineOrderNotification($order));
            }
        } catch (\Throwable $e) {
            Log::error('Error al notificar pedido en línea: '.$e->getMessage());
        }
    }
}
