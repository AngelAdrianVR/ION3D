<?php

namespace Tests\Feature;

use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CheckoutPaymentTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('online_payments_enabled', true);
        Setting::set('payment_gateway_enabled', true);
        Setting::set('mp_sandbox', true);
        Setting::set('mp_test_cards_enabled', true);
        Setting::setEncrypted('mp_access_token', 'TEST-ACCESS-TOKEN');
        Setting::setEncrypted('mp_public_key', 'TEST-PUBLIC-KEY');

        $this->product = Product::create([
            'sku' => 'TEST-1',
            'name' => 'Producto de prueba',
            'description' => 'Producto para pruebas',
            'cost_price' => 50,
            'sale_price' => 100,
            'stock_quantity' => 10,
            'is_active' => true,
        ]);
    }

    public function test_sandbox_card_payment_is_approved_and_updates_stock(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/orders' => Http::response($this->approvedOrderResponse(), 201),
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            ...$this->cardPayload(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->firstOrFail();

        $this->assertSame('paid', $order->status);
        $this->assertSame('ORD-TEST-123', $order->mp_order_id);
        $this->assertSame('PAY-TEST-123', $order->mp_payment_id);
        $this->assertSame('card', $order->payment_method);
        $this->assertSame('master', $order->mp_payment_method_id);
        $this->assertTrue($order->is_test);
        $this->assertNotNull($order->paid_at);

        $this->assertSame(9, $this->product->fresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $this->product->id,
            'reference_type' => OnlineOrder::class,
            'reference_id' => $order->id,
            'quantity' => -1,
        ]);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/orders')
            && $request['transactions']['payments'][0]['payment_method']['token'] === 'CARD-TOKEN-123'
            && $request['transactions']['payments'][0]['payment_method']['id'] === 'master'
            && $request['transactions']['payments'][0]['payment_method']['type'] === 'credit_card'
            && ! isset($request['card_number'])
            && $request['total_amount'] === '100.00'
            && str_ends_with((string) $request['payer']['email'], '@testuser.com'));

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/v1/card_tokens'));
    }

    public function test_sandbox_debit_card_uses_debit_payment_method(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/orders' => Http::response($this->approvedOrderResponse([
                'payment' => [
                    'id' => 'PAY-DEBIT-123',
                    'payment_method' => [
                        'id' => 'debmaster',
                        'type' => 'debit_card',
                    ],
                ],
            ]), 201),
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            ...$this->cardPayload([
                'payment_method_id' => 'debmaster',
            ]),
        ])->assertRedirect()->assertSessionHasNoErrors();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/orders')
            && $request['transactions']['payments'][0]['payment_method']['id'] === 'debmaster'
            && $request['transactions']['payments'][0]['payment_method']['type'] === 'debit_card');
    }

    public function test_sandbox_oxxo_payment_keeps_order_pending_with_ticket(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/orders' => Http::response([
                'id' => 'ORD-OXXO-123',
                'status' => 'action_required',
                'status_detail' => 'waiting_payment',
                'external_reference' => 'REF-TEST',
                'total_amount' => '100.00',
                'transactions' => ['payments' => [[
                    'id' => 192768020881,
                    'amount' => '100.00',
                    'status' => 'action_required',
                    'status_detail' => 'waiting_payment',
                    'payment_method' => [
                        'id' => 'oxxo',
                        'type' => 'ticket',
                        'ticket_url' => 'https://mercadopago.test/oxxo/192768020881',
                        'barcode_content' => '780000006011171038',
                    ],
                ]]],
            ], 201),
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            'payment_method' => 'oxxo',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->firstOrFail();

        $this->assertSame('pending', $order->status);
        $this->assertSame('oxxo', $order->payment_method);
        $this->assertSame('ORD-OXXO-123', $order->mp_order_id);
        $this->assertSame('oxxo', $order->mp_payment_method_id);
        $this->assertSame('https://mercadopago.test/oxxo/192768020881', $order->mp_ticket_url);
        $this->assertSame('780000006011171038', $order->mp_barcode);
        $this->assertSame(10, $this->product->fresh()->stock_quantity);
    }

    public function test_sandbox_transfer_payment_keeps_order_pending_with_ticket(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/orders' => Http::response([
                'id' => 'ORD-SPEI-123',
                'status' => 'action_required',
                'status_detail' => 'waiting_transfer',
                'external_reference' => 'REF-TEST',
                'total_amount' => '100.00',
                'transactions' => ['payments' => [[
                    'id' => 192766816003,
                    'amount' => '100.00',
                    'status' => 'action_required',
                    'status_detail' => 'waiting_transfer',
                    'payment_method' => [
                        'id' => 'clabe',
                        'type' => 'bank_transfer',
                        'ticket_url' => 'https://mercadopago.test/transfer/192766816003',
                    ],
                ]]],
            ], 201),
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            'payment_method' => 'transfer',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->firstOrFail();

        $this->assertSame('pending', $order->status);
        $this->assertSame('transfer', $order->payment_method);
        $this->assertSame('ORD-SPEI-123', $order->mp_order_id);
        $this->assertSame('clabe', $order->mp_payment_method_id);
        $this->assertSame('https://mercadopago.test/transfer/192766816003', $order->mp_ticket_url);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/orders')
            && $request['transactions']['payments'][0]['payment_method']['id'] === 'clabe'
            && $request['transactions']['payments'][0]['payment_method']['type'] === 'bank_transfer'
            && isset($request['payer']['identification'])
            && str_ends_with((string) $request['payer']['email'], '@testuser.com'));
    }

    public function test_sandbox_card_rejects_unsupported_payment_method(): void
    {
        Http::fake();

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            ...$this->cardPayload(['payment_method_id' => 'unsupported']),
        ])->assertSessionHasErrors('payment_method_id');

        $this->assertSame(0, OnlineOrder::query()->count());
        Http::assertNothingSent();
    }

    public function test_sandbox_requires_email_and_payment_method(): void
    {
        Http::fake();

        $this->post(route('checkout.store'), [
            ...$this->basePayload(['customer_email' => null]),
            ...$this->cardPayload(),
        ])->assertSessionHasErrors('customer_email');

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
        ])->assertSessionHasErrors('payment_method');

        $this->assertSame(0, OnlineOrder::query()->count());
        Http::assertNothingSent();
    }

    public function test_sandbox_blocks_production_credentials(): void
    {
        Setting::setEncrypted('mp_access_token', 'APP_USR-PRODUCTION-TOKEN');
        Http::fake();

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            ...$this->cardPayload(),
        ])->assertSessionHasErrors('payment');

        $this->assertSame(0, OnlineOrder::query()->count());

        // Solo se consulta la cuenta para verificar que el token no es de prueba.
        Http::assertNotSent(fn ($request) => ! str_contains($request->url(), '/users/me'));
    }

    public function test_sandbox_payment_uses_a_client_created_card_token(): void
    {
        Cache::flush();
        Setting::setEncrypted('mp_access_token', 'APP_USR-TEST-ACCOUNT-TOKEN');

        Http::fake([
            'api.mercadopago.com/users/me*' => Http::response([
                'id' => 123456789,
                'nickname' => 'TESTUSER123456789',
                'email' => 'test_user_123456789@testuser.com',
                'tags' => ['test_user'],
            ], 200),
            'api.mercadopago.com/v1/orders' => Http::response($this->approvedOrderResponse(), 201),
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            ...$this->cardPayload(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('paid', OnlineOrder::query()->firstOrFail()->status);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/orders'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/v1/card_tokens'));
    }

    public function test_sandbox_declined_card_keeps_friendly_detail_message(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/orders' => Http::response([
                'errors' => [[
                    'code' => 'failed',
                    'message' => 'The following transactions failed',
                    'details' => ['PAY-FAIL-1: rejected_by_issuer'],
                ]],
                'data' => [
                    'id' => 'ORD-FAIL-1',
                    'status' => 'failed',
                    'status_detail' => 'failed',
                    'external_reference' => 'REF-TEST',
                    'transactions' => ['payments' => [[
                        'id' => 'PAY-FAIL-1',
                        'status' => 'failed',
                        'status_detail' => 'rejected_by_issuer',
                        'payment_method' => ['id' => 'master', 'type' => 'credit_card'],
                    ]]],
                ],
            ], 402),
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            ...$this->cardPayload(),
        ])->assertSessionHasErrors('payment');

        $order = OnlineOrder::query()->firstOrFail();

        $this->assertSame('failed', $order->status);
        $this->assertStringContainsString('El emisor de la tarjeta rechazó el pago', $order->mp_payment_status_detail);
    }

    public function test_sandbox_live_credentials_error_shows_helpful_message(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/orders' => Http::response([
                'message' => 'Unauthorized use of live credentials',
                'error' => 'unauthorized',
                'status' => 401,
                'cause' => [['code' => 7, 'description' => 'Unauthorized use of live credentials']],
            ], 401),
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            ...$this->cardPayload(),
        ])->assertSessionHasErrors('payment');

        $order = OnlineOrder::query()->firstOrFail();

        $this->assertSame('failed', $order->status);
        $this->assertStringContainsString('credenciales live', $order->mp_payment_status_detail);
        $this->assertStringContainsString('No cambies APP_USR- por TEST-', $order->mp_payment_status_detail);
    }

    public function test_order_webhook_updates_pending_order(): void
    {
        $order = OnlineOrder::create([
            'folio' => '54321',
            'reference' => 'REF-WEBHOOK-1',
            'customer_name' => 'Cliente Prueba',
            'customer_phone' => '3312345678',
            'customer_email' => 'cliente@example.com',
            'shipping_address' => ['street' => 'Av. Prueba'],
            'subtotal' => 100,
            'discount_total' => 0,
            'shipping_cost' => 0,
            'total' => 100,
            'status' => 'pending',
            'payment_method' => 'card',
            'is_test' => true,
            'mp_order_id' => 'ORD-WEBHOOK-1',
        ]);

        $order->items()->create([
            'product_id' => $this->product->id,
            'name' => $this->product->name,
            'sku' => $this->product->sku,
            'unit_price' => 100,
            'quantity' => 1,
        ]);

        Http::fake([
            'api.mercadopago.com/v1/orders/ORD-WEBHOOK-1' => Http::response([
                'id' => 'ORD-WEBHOOK-1',
                'status' => 'processed',
                'status_detail' => 'accredited',
                'external_reference' => 'REF-WEBHOOK-1',
                'total_amount' => '100.00',
                'transactions' => ['payments' => [[
                    'id' => 'PAY-WEBHOOK-1',
                    'amount' => '100.00',
                    'status' => 'processed',
                    'status_detail' => 'accredited',
                    'payment_method' => ['id' => 'master', 'type' => 'credit_card'],
                ]]],
            ], 200),
        ]);

        $this->post(route('mercadopago.webhook'), [
            'type' => 'order',
            'data' => ['id' => 'ORD-WEBHOOK-1'],
        ])->assertOk()->assertJson(['received' => true]);

        $order->refresh();

        $this->assertSame('paid', $order->status);
        $this->assertSame('PAY-WEBHOOK-1', $order->mp_payment_id);
        $this->assertSame(9, $this->product->fresh()->stock_quantity);
    }

    public function test_production_uses_checkout_pro(): void
    {
        Setting::set('mp_sandbox', false);
        Setting::setEncrypted('mp_access_token', 'APP_USR-PRODUCTION-TOKEN');

        Http::fake([
            'api.mercadopago.com/checkout/preferences' => Http::response([
                'id' => 'PREF-123',
                'init_point' => 'https://mercadopago.test/checkout/PREF-123',
                'sandbox_init_point' => 'https://sandbox.mercadopago.test/checkout/PREF-123',
            ], 201),
        ]);

        $response = $this->post(route('checkout.store'), [
            ...$this->basePayload(),
        ]);

        $response->assertRedirect('https://mercadopago.test/checkout/PREF-123');

        $order = OnlineOrder::query()->firstOrFail();

        $this->assertSame('pending', $order->status);
        $this->assertSame('PREF-123', $order->mp_preference_id);
        $this->assertSame('mercadopago', $order->payment_method);
        $this->assertFalse($order->is_test);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/checkout/preferences'));
    }

    private function approvedOrderResponse(array $overrides = []): array
    {
        $payment = array_merge([
            'id' => 'PAY-TEST-123',
            'amount' => '100.00',
            'status' => 'processed',
            'status_detail' => 'accredited',
            'payment_method' => [
                'id' => 'master',
                'type' => 'credit_card',
                'token' => 'CARD-TOKEN-123',
                'installments' => 1,
            ],
        ], $overrides['payment'] ?? []);

        return array_merge([
            'id' => 'ORD-TEST-123',
            'status' => 'processed',
            'status_detail' => 'accredited',
            'external_reference' => 'REF-TEST',
            'total_amount' => '100.00',
            'currency' => 'MXN',
            'created_date' => now()->toIso8601String(),
            'last_updated_date' => now()->toIso8601String(),
            'transactions' => ['payments' => [$payment]],
        ], array_diff_key($overrides, ['payment' => null]));
    }

    private function basePayload(array $overrides = []): array
    {
        return array_merge([
            'customer_name' => 'Cliente Prueba',
            'customer_phone' => '3312345678',
            'customer_email' => 'cliente@example.com',
            'street' => 'Av. Prueba',
            'exterior_number' => '123',
            'interior_number' => null,
            'colonia' => 'Centro',
            'postal_code' => '44100',
            'city' => 'Guadalajara',
            'state' => 'Jalisco',
            'notes' => null,
            'items' => [
                ['id' => $this->product->id, 'quantity' => 1],
            ],
        ], $overrides);
    }

    private function cardPayload(array $overrides = []): array
    {
        return array_merge([
            'payment_method' => 'card',
            'card_token' => 'CARD-TOKEN-123',
            'payment_method_id' => 'master',
            'installments' => 1,
        ], $overrides);
    }
}
