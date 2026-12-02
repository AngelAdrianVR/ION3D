<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\OnlineOrder;
use App\Models\OnlineOrderItem;
use App\Models\Product;
use App\Models\User;
use App\Notifications\NewOnlineOrderNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

class MercadoPagoService
{
    private const BASE_URL = 'https://api.mercadopago.com';

    public function accessToken(): ?string
    {
        return config('services.mercadopago.access_token');
    }

    public function isConfigured(): bool
    {
        return filled($this->accessToken());
    }

    /**
     * Crea una preferencia de pago (Checkout Pro).
     *
     * @return array{id: ?string, init_point: string}
     */
    public function createPreference(OnlineOrder $order): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Mercado Pago no está configurado: falta MERCADOPAGO_ACCESS_TOKEN.');
        }

        $order->loadMissing('items');

        $payer = array_filter([
            'name' => $order->customer_name,
            'email' => $order->customer_email,
        ]);

        $checkoutReference = $order->folio ?: $order->reference;

        $payload = [
            'items' => $order->items->map(function (OnlineOrderItem $item) {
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
            })->values()->all(),
            'back_urls' => [
                'success' => route('checkout.result', ['reference' => $checkoutReference]),
                'failure' => route('checkout.result', ['reference' => $checkoutReference]),
                'pending' => route('checkout.result', ['reference' => $checkoutReference]),
            ],
            'notification_url' => route('mercadopago.webhook'),
            'external_reference' => $order->reference,
            'statement_descriptor' => 'NODO 3D',
        ];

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
        $initPoint = config('services.mercadopago.sandbox')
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
