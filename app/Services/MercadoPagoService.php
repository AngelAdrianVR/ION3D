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
        'invalid security_code_length' => 'El CVV no tiene la longitud correcta para esta tarjeta.',
        'card token not found' => 'La tarjeta no pudo validarse. Vuelve a intentarlo.',
        'invalid card_number' => 'El número de tarjeta no es válido.',
        'invalid expiration' => 'La fecha de vencimiento de la tarjeta no es válida.',
        'not_result_by_params' => 'No se pudo procesar el pago con los datos proporcionados.',
        'invalid payment_method_id' => 'El método de pago seleccionado no está disponible.',
        'internal_error' => 'Mercado Pago tuvo un problema temporal y no pudo procesar la operación. Intenta de nuevo en unos minutos o usa otro método de pago.',
        'unauthorized use of live credentials' => 'Mercado Pago rechazó la operación porque el Access Token es de producción (live) y el modo sandbox está activo. Copia el Access Token del entorno Prueba en Integraciones → tu aplicación → selector Prueba.',
        'invalid access token' => 'El Access Token de Mercado Pago no es válido. Vuelve a copiarlo desde Integraciones → tu aplicación sin modificar el prefijo.',
        'access is unauthorized' => 'El Access Token de Mercado Pago no es válido. Vuelve a copiarlo desde Integraciones → tu aplicación sin modificar el prefijo.',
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
            return null;
        }

        if (! $this->usesTestAccount()) {
            return 'El modo sandbox requiere un Access Token de prueba. Estas credenciales se copian de Integraciones → tu aplicación → entorno Prueba y pueden empezar con TEST- o APP_USR-; no modifiques el prefijo del token.';
        }

        if ($this->credentialIsLive() === true) {
            return 'El Access Token configurado es de producción (live) y el modo sandbox está activo, por lo que Mercado Pago rechazará los pagos de prueba. Copia el Access Token del entorno Prueba en Integraciones → tu aplicación → selector Prueba.';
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
     * Confirma si la credencial es "live" (producción). Mercado Pago entrega
     * tokens de prueba nuevos con el mismo prefijo APP_USR que los de
     * producción, así que la única forma fiable de distinguirlos es crear un
     * card token de prueba y leer live_mode. Se cachea por token.
     */
    public function credentialIsLive(): ?bool
    {
        $token = (string) $this->accessToken();

        if ($token === '') {
            return null;
        }

        $cacheKey = 'mp-live-mode-'.sha1($token);
        $cached = Cache::get($cacheKey);

        if (is_bool($cached)) {
            return $cached;
        }

        try {
            $response = Http::withToken($token)->acceptJson()->timeout(15)->post(self::BASE_URL.'/v1/card_tokens', [
                'card_number' => '5474925432670366',
                'security_code' => '123',
                'expiration_month' => 11,
                'expiration_year' => 2030,
                'cardholder' => ['name' => 'APRO'],
            ]);
        } catch (\Throwable $e) {
            return null;
        }

        $liveMode = $response->successful() ? $response->json('live_mode') : null;

        if (! is_bool($liveMode)) {
            return null;
        }

        Cache::put($cacheKey, $liveMode, now()->addMinutes(10));

        return $liveMode;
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
            return $this->credentialReport(false, 'El Access Token no es válido. Cópialo de nuevo desde Integraciones → tu aplicación sin cambiar el prefijo.');
        }

        $account = $response->successful() && is_array($response->json()) ? $response->json() : null;

        if (! $account) {
            return $this->credentialReport(false, 'Mercado Pago no devolvió los datos de la cuenta (HTTP '.$response->status().').');
        }

        $liveMode = $this->credentialIsLive();

        if ($liveMode === true) {
            $ok = ! $this->isSandbox();

            return $this->credentialReport(
                $ok,
                $ok
                    ? 'Credenciales de producción (live) válidas.'
                    : 'El Access Token es de producción (live) y el modo sandbox está activo. Copia el token del entorno Prueba en Integraciones.',
                $liveMode,
                $account
            );
        }

        if ($liveMode === false) {
            $ok = $this->isSandbox();

            return $this->credentialReport(
                $ok,
                $ok
                    ? 'Credenciales de prueba válidas.'
                    : 'Las credenciales son de prueba y el modo producción está activo. Activa el sandbox o usa las credenciales reales.',
                $liveMode,
                $account
            );
        }

        $isTestAccount = $this->accountIsTest($account);
        $ok = $this->isSandbox() ? $isTestAccount : ! $isTestAccount;

        return $this->credentialReport(
            $ok,
            $ok
                ? 'No se pudo confirmar el entorno, pero la cuenta parece corresponder al modo configurado.'
                : 'No se pudo confirmar el entorno del token. Revisa que sea el del selector correcto.',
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
     * Consulta un pago directamente en la API de Mercado Pago.
     */
    public function getPayment(string|int $paymentId): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(30)
            ->get(self::BASE_URL.'/v1/payments/'.$paymentId);

        return $response->successful() ? $response->json() : null;
    }

    /**
     * Crea un token de tarjeta usando el Access Token configurado. Se usa
     * únicamente en el flujo sandbox; en producción el pago se delega a
     * Checkout Pro para que Mercado Pago capture los datos de la tarjeta.
     */
    public function createCardToken(array $card): array
    {
        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(30)
            ->post(self::BASE_URL.'/v1/card_tokens', [
                'card_number' => preg_replace('/\D+/', '', (string) $card['card_number']),
                'security_code' => (string) $card['security_code'],
                'expiration_month' => (int) $card['expiration_month'],
                'expiration_year' => (int) $card['expiration_year'],
                'cardholder' => [
                    'name' => trim((string) $card['card_holder']),
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException($this->errorMessage($response, 'No se pudo validar la tarjeta.'));
        }

        return $response->json();
    }

    /**
     * Crea un pago en Mercado Pago (Checkout API). Se usa para el flujo
     * sandbox de tarjeta, OXXO y transferencia.
     */
    public function createPayment(OnlineOrder $order, array $payload): array
    {
        $payload = array_merge([
            'transaction_amount' => (float) $order->total,
            'description' => 'Pedido '.$order->folio,
            'external_reference' => $order->reference,
            'statement_descriptor' => 'NODO 3D',
            'payer' => $this->payerFor($order),
        ], $payload);

        if ($this->canReceiveWebhooks()) {
            $payload['notification_url'] = route('mercadopago.webhook');
        }

        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(30)
            ->withHeaders(['X-Idempotency-Key' => (string) Str::uuid()])
            ->post(self::BASE_URL.'/v1/payments', $payload);

        if ($response->failed()) {
            throw new RuntimeException($this->errorMessage($response, 'Mercado Pago rechazó el pago.'));
        }

        return $response->json();
    }

    public function createCardPayment(OnlineOrder $order, array $card, int $installments = 1): array
    {
        $token = $this->createCardToken($card);

        return $this->createPayment($order, [
            'token' => $token['id'],
            'installments' => max(1, min(12, $installments)),
            'payment_method_id' => $this->paymentMethodIdFor($card['card_number'], $card['card_type'] ?? 'credit'),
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

    public function brandFromNumber(string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', $number);

        if (preg_match('/^4/', $digits)) {
            return 'visa';
        }

        if (preg_match('/^3[47]/', $digits)) {
            return 'amex';
        }

        if (preg_match('/^5[1-5]/', $digits) || preg_match('/^2(2[2-9]|[3-6]|7[01]|720)/', $digits)) {
            return 'mastercard';
        }

        return null;
    }

    public function paymentMethodIdFor(string $number, string $cardType = 'credit'): string
    {
        $brand = $this->brandFromNumber($number);

        if (! $brand) {
            throw new RuntimeException('La marca de la tarjeta no está soportada. Usa Visa, Mastercard o American Express.');
        }

        if ($brand === 'amex') {
            return 'amex';
        }

        if ($cardType === 'debit') {
            return $brand === 'visa' ? 'debvisa' : 'debmaster';
        }

        return $brand === 'mastercard' ? 'master' : 'visa';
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
        $cause = (string) $response->json('cause.0.description');
        $message = (string) ($response->json('message') ?? $response->body());
        $detail = $cause ?: $message;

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
