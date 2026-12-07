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
            'api.mercadopago.com/v1/card_tokens*' => Http::response(['id' => 'CARD-TOKEN-123'], 201),
            'api.mercadopago.com/v1/payments' => Http::response([
                'id' => 987654,
                'status' => 'approved',
                'status_detail' => 'accredited',
                'payment_method_id' => 'master',
                'payment_type_id' => 'credit_card',
            ], 201),
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            ...$this->cardPayload(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->firstOrFail();

        $this->assertSame('paid', $order->status);
        $this->assertSame('987654', $order->mp_payment_id);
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

        Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/card_tokens')
            && $request['card_number'] === '5474925432670366');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/payments')
            && $request['token'] === 'CARD-TOKEN-123'
            && $request['payment_method_id'] === 'master'
            && (float) $request['transaction_amount'] === 100.0
            && str_ends_with((string) $request['payer']['email'], '@testuser.com'));
    }

    public function test_sandbox_debit_card_uses_debit_payment_method(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/card_tokens*' => Http::response(['id' => 'CARD-TOKEN-DEBIT'], 201),
            'api.mercadopago.com/v1/payments' => Http::response([
                'id' => 111222,
                'status' => 'approved',
                'status_detail' => 'accredited',
                'payment_method_id' => 'debmaster',
                'payment_type_id' => 'debit_card',
            ], 201),
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            ...$this->cardPayload([
                'card_number' => '5579 0534 6148 2647',
                'card_security_code' => '1234',
                'card_type' => 'debit',
            ]),
        ])->assertRedirect()->assertSessionHasNoErrors();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/payments')
            && $request['payment_method_id'] === 'debmaster');
    }

    public function test_sandbox_oxxo_payment_keeps_order_pending_with_ticket(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/payments' => Http::response([
                'id' => 555444,
                'status' => 'pending',
                'status_detail' => 'pending_waiting_payment',
                'payment_method_id' => 'oxxo',
                'payment_type_id' => 'ticket',
                'transaction_details' => [
                    'external_resource_url' => 'https://mercadopago.test/oxxo/555444',
                    'barcode' => ['content' => '780000006011171038'],
                ],
            ], 201),
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            'payment_method' => 'oxxo',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->firstOrFail();

        $this->assertSame('pending', $order->status);
        $this->assertSame('oxxo', $order->payment_method);
        $this->assertSame('oxxo', $order->mp_payment_method_id);
        $this->assertSame('https://mercadopago.test/oxxo/555444', $order->mp_ticket_url);
        $this->assertSame('780000006011171038', $order->mp_barcode);
        $this->assertSame(10, $this->product->fresh()->stock_quantity);
    }

    public function test_sandbox_transfer_payment_keeps_order_pending_with_ticket(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/payments' => Http::response([
                'id' => 666777,
                'status' => 'pending',
                'status_detail' => 'pending_waiting_transfer',
                'payment_method_id' => 'clabe',
                'payment_type_id' => 'bank_transfer',
                'transaction_details' => [
                    'external_resource_url' => 'https://mercadopago.test/transfer/666777',
                ],
            ], 201),
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            'payment_method' => 'transfer',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->firstOrFail();

        $this->assertSame('pending', $order->status);
        $this->assertSame('transfer', $order->payment_method);
        $this->assertSame('clabe', $order->mp_payment_method_id);
        $this->assertSame('https://mercadopago.test/transfer/666777', $order->mp_ticket_url);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/payments')
            && $request['payment_method_id'] === 'clabe'
            && isset($request['payer']['identification'])
            && str_ends_with((string) $request['payer']['email'], '@testuser.com'));
    }

    public function test_sandbox_card_rejects_unsupported_brand(): void
    {
        Http::fake();

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            ...$this->cardPayload(['card_number' => '9999 9999 9999 9999']),
        ])->assertSessionHasErrors('card_number');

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

    public function test_sandbox_blocks_live_credentials_before_payment(): void
    {
        Cache::flush();
        Setting::setEncrypted('mp_access_token', 'APP_USR-4349955720506836-120615-abcdef-3906280635');

        Http::fake([
            'api.mercadopago.com/users/me*' => Http::response([
                'id' => 3906280635,
                'nickname' => 'TESTUSER6347261980786894230',
                'email' => 'test_user_6347261980786894230@testuser.com',
                'tags' => ['test_user'],
            ], 200),
            'api.mercadopago.com/v1/card_tokens*' => Http::response(['id' => 'CARD-TOKEN', 'live_mode' => true], 201),
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            ...$this->cardPayload(),
        ])->assertInvalid(['payment' => 'producción (live)']);

        $this->assertSame(0, OnlineOrder::query()->count());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/v1/payments'));
    }

    public function test_sandbox_declined_payment_keeps_long_detail_message(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/card_tokens*' => Http::response(['id' => 'CARD-TOKEN-123'], 201),
            'api.mercadopago.com/v1/payments' => Http::response([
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
        $this->assertStringContainsString('producción (live)', $order->mp_payment_status_detail);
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
            'card_number' => '5474 9254 3267 0366',
            'card_holder' => 'APRO',
            'card_expiration_month' => 11,
            'card_expiration_year' => 30,
            'card_security_code' => '123',
            'card_type' => 'credit',
            'installments' => 1,
        ], $overrides);
    }
}
