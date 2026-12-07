<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CouponTest extends TestCase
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
            'sku' => 'TEST-COUPON',
            'name' => 'Producto con cupón',
            'description' => 'Producto para pruebas de cupones',
            'cost_price' => 50,
            'sale_price' => 100,
            'stock_quantity' => 10,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_create_update_and_delete_a_coupon(): void
    {
        $user = $this->authorizedUser();

        $this->actingAs($user)
            ->post(route('coupons.store'), [
                'code' => 'nodo10',
                'discount_type' => 'percentage',
                'discount_value' => 10,
                'is_active' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $coupon = Coupon::query()->firstOrFail();

        $this->assertSame('NODO10', $coupon->code);
        $this->assertSame('percentage', $coupon->discount_type);
        $this->assertEquals(10, (float) $coupon->discount_value);
        $this->assertTrue($coupon->is_active);

        $this->actingAs($user)
            ->put(route('coupons.update', $coupon), [
                'code' => 'NODO15',
                'discount_type' => 'fixed',
                'discount_value' => 15,
                'is_active' => false,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $coupon->refresh();

        $this->assertSame('NODO15', $coupon->code);
        $this->assertSame('fixed', $coupon->discount_type);
        $this->assertEquals(15, (float) $coupon->discount_value);
        $this->assertFalse($coupon->is_active);

        $this->actingAs($user)
            ->delete(route('coupons.destroy', $coupon))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('coupons', ['id' => $coupon->id]);
    }

    public function test_coupon_codes_are_unique_and_percentage_cannot_exceed_100(): void
    {
        $user = $this->authorizedUser();

        Coupon::create([
            'code' => 'NODO10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->post(route('coupons.store'), [
                'code' => 'nodo10',
                'discount_type' => 'percentage',
                'discount_value' => 20,
                'is_active' => true,
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($user)
            ->post(route('coupons.store'), [
                'code' => 'NODO50',
                'discount_type' => 'percentage',
                'discount_value' => 150,
                'is_active' => true,
            ])
            ->assertSessionHasErrors('discount_value');
    }

    public function test_coupon_admin_requires_orders_permission(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)->get(route('coupons.index'))->assertForbidden();
        $this->actingAs($user)->post(route('coupons.store'), [
            'code' => 'NOPE',
            'discount_type' => 'fixed',
            'discount_value' => 5,
        ])->assertForbidden();
    }

    public function test_validate_endpoint_applies_coupons_sequentially(): void
    {
        Setting::set('max_coupons_per_sale', 2);

        Coupon::create([
            'code' => 'P10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'is_active' => true,
        ]);

        Coupon::create([
            'code' => 'F50',
            'discount_type' => 'fixed',
            'discount_value' => 50,
            'is_active' => true,
        ]);

        $response = $this->postJson(route('checkout.coupons.validate'), [
            'codes' => ['p10', 'f50'],
            'subtotal' => 300,
        ])->assertOk();

        $response->assertJsonCount(2, 'coupons');

        $this->assertEquals(30, $response->json('coupons.0.discount'));
        $this->assertEquals(50, $response->json('coupons.1.discount'));
        $this->assertEquals(80, $response->json('discount_total'));
        $this->assertEquals(220, $response->json('total'));
        $this->assertNull($response->json('minimum_error'));
    }

    public function test_validate_endpoint_respects_max_coupons_per_sale_and_minimum_amount(): void
    {
        Setting::set('max_coupons_per_sale', 1);

        foreach (['P10', 'F50'] as $code) {
            Coupon::create([
                'code' => $code,
                'discount_type' => $code === 'P10' ? 'percentage' : 'fixed',
                'discount_value' => $code === 'P10' ? 10 : 50,
                'is_active' => true,
            ]);
        }

        $this->postJson(route('checkout.coupons.validate'), [
            'codes' => ['P10', 'F50'],
            'subtotal' => 100,
        ])->assertStatus(422)->assertJsonValidationErrors('coupons');

        $response = $this->postJson(route('checkout.coupons.validate'), [
            'codes' => ['P10'],
            'subtotal' => 5,
        ])->assertOk();

        $this->assertNotNull($response->json('minimum_error'));
    }

    public function test_validate_endpoint_rejects_inactive_or_missing_coupons(): void
    {
        Coupon::create([
            'code' => 'OLD',
            'discount_type' => 'fixed',
            'discount_value' => 10,
            'is_active' => false,
        ]);

        $this->postJson(route('checkout.coupons.validate'), [
            'codes' => ['OLD'],
            'subtotal' => 100,
        ])->assertStatus(422)->assertJsonValidationErrors('coupons');

        $this->postJson(route('checkout.coupons.validate'), [
            'codes' => ['MISSING'],
            'subtotal' => 100,
        ])->assertStatus(422)->assertJsonValidationErrors('coupons');
    }

    public function test_checkout_applies_discount_and_records_usage_when_paid(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/orders' => Http::response([
                'id' => 'ORD-COUPON-1',
                'status' => 'processed',
                'status_detail' => 'accredited',
                'external_reference' => 'REF-COUPON',
                'total_amount' => '80.00',
                'transactions' => ['payments' => [[
                    'id' => 'PAY-COUPON-1',
                    'amount' => '80.00',
                    'status' => 'processed',
                    'status_detail' => 'accredited',
                    'payment_method' => [
                        'id' => 'master',
                        'type' => 'credit_card',
                        'token' => 'CARD-TOKEN-COUPON',
                        'installments' => 1,
                    ],
                ]]],
            ], 201),
        ]);

        $coupon = Coupon::create([
            'code' => 'NODO20',
            'discount_type' => 'percentage',
            'discount_value' => 20,
            'is_active' => true,
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload(),
            ...$this->cardPayload(),
            'coupons' => ['NODO20'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->firstOrFail();

        $this->assertSame('paid', $order->status);
        $this->assertEquals(20, (float) $order->discount_total);
        $this->assertEquals(80, (float) $order->total);
        $this->assertSame('NODO20', $order->coupons[0]['code']);
        $this->assertNotNull($order->coupons_applied_at);

        $this->assertDatabaseHas('coupon_usages', [
            'coupon_id' => $coupon->id,
            'online_order_id' => $order->id,
            'folio' => $order->folio,
        ]);

        $this->assertSame(1, $coupon->fresh()->usage_count);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/orders')
            && $request['total_amount'] === '80.00'
            && $request['transactions']['payments'][0]['amount'] === '80.00');
    }

    public function test_checkout_rejects_totals_below_the_minimum_amount(): void
    {
        Http::fake();

        $cheapProduct = Product::create([
            'sku' => 'CHEAP-1',
            'name' => 'Producto de $3',
            'description' => 'Producto barato',
            'cost_price' => 1,
            'sale_price' => 3,
            'stock_quantity' => 5,
            'is_active' => true,
        ]);

        $this->post(route('checkout.store'), [
            ...$this->basePayload([
                'items' => [['id' => $cheapProduct->id, 'quantity' => 1]],
            ]),
            ...$this->cardPayload(),
        ])->assertSessionHasErrors('payment');

        $this->assertSame(0, OnlineOrder::query()->count());
        Http::assertNothingSent();
    }

    public function test_coupon_with_usages_cannot_be_deleted(): void
    {
        $user = $this->authorizedUser();

        $coupon = Coupon::create([
            'code' => 'USED',
            'discount_type' => 'fixed',
            'discount_value' => 10,
            'is_active' => true,
            'usage_count' => 1,
        ]);

        $order = OnlineOrder::create([
            'folio' => '100001',
            'reference' => (string) \Illuminate\Support\Str::uuid(),
            'customer_name' => 'Cliente Prueba',
            'customer_phone' => '3312345678',
            'shipping_address' => [],
            'subtotal' => 100,
            'discount_total' => 10,
            'shipping_cost' => 0,
            'total' => 90,
            'status' => 'paid',
        ]);

        CouponUsage::create([
            'coupon_id' => $coupon->id,
            'online_order_id' => $order->id,
            'folio' => $order->folio,
            'discount_amount' => 10,
        ]);

        $this->actingAs($user)
            ->delete(route('coupons.destroy', $coupon))
            ->assertSessionHasErrors('coupon');

        $this->assertDatabaseHas('coupons', ['id' => $coupon->id]);
    }

    public function test_coupon_index_renders_coupons_and_settings(): void
    {
        $user = $this->authorizedUser();

        Coupon::create([
            'code' => 'NODO10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'is_active' => true,
        ]);

        Setting::set('max_coupons_per_sale', 2);

        $this->actingAs($user)
            ->get(route('coupons.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Coupons/Index')
                ->where('settings.max_coupons_per_sale', 2)
                ->where('settings.max_options', [1, 2, 3])
                ->has('coupons', 1)
                ->where('coupons.0.code', 'NODO10')
                ->where('coupons.0.discount_label', '10%'));
    }

    public function test_coupon_usages_expose_buyer_products_and_totals(): void
    {
        $user = $this->authorizedUser();

        $coupon = Coupon::create([
            'code' => 'NODO10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'is_active' => true,
            'usage_count' => 1,
        ]);

        $order = OnlineOrder::create([
            'folio' => '100002',
            'reference' => (string) \Illuminate\Support\Str::uuid(),
            'customer_name' => 'Angel Comprador',
            'customer_phone' => '3312345678',
            'shipping_address' => [],
            'subtotal' => 1500,
            'discount_total' => 150,
            'shipping_cost' => 0,
            'total' => 1350,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $order->items()->create([
            'product_id' => $this->product->id,
            'name' => 'Mueble Block',
            'sku' => 'TEST-COUPON',
            'image_url' => '/storage/mueble-block.png',
            'unit_price' => 1500,
            'quantity' => 1,
        ]);

        CouponUsage::create([
            'coupon_id' => $coupon->id,
            'online_order_id' => $order->id,
            'folio' => $order->folio,
            'discount_amount' => 150,
        ]);

        $this->actingAs($user)
            ->get(route('coupons.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Coupons/Index')
                ->where('coupons.0.usages.0.folio', '100002')
                ->where('coupons.0.usages.0.order.id', $order->id)
                ->where('coupons.0.usages.0.order.customer_name', 'Angel Comprador')
                ->where('coupons.0.usages.0.order.items.0.name', 'Mueble Block')
                ->where('coupons.0.usages.0.order.items.0.image_url', '/storage/mueble-block.png')
                ->where('coupons.0.usages.0.order.subtotal', fn ($value) => (float) $value === 1500.0)
                ->where('coupons.0.usages.0.order.total', fn ($value) => (float) $value === 1350.0));
    }

    public function test_admin_can_toggle_coupon_status(): void
    {
        $user = $this->authorizedUser();

        $coupon = Coupon::create([
            'code' => 'TOGGLE',
            'discount_type' => 'fixed',
            'discount_value' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->patch(route('coupons.toggle', $coupon))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertFalse($coupon->fresh()->is_active);

        $this->actingAs($user)
            ->patch(route('coupons.toggle', $coupon))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue($coupon->fresh()->is_active);
    }

    public function test_toggle_coupon_requires_orders_permission(): void
    {
        $coupon = Coupon::create([
            'code' => 'TOGGLE',
            'discount_type' => 'fixed',
            'discount_value' => 10,
            'is_active' => true,
        ]);

        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)
            ->patch(route('coupons.toggle', $coupon))
            ->assertForbidden();

        $this->assertTrue($coupon->fresh()->is_active);
    }

    private function authorizedUser(): User
    {
        Permission::query()->firstOrCreate(
            ['name' => 'orders.index', 'guard_name' => 'web'],
            ['description' => 'Acceso a ventas', 'module' => 'Punto de venta']
        );

        $user = User::factory()->create(['is_active' => true]);
        $user->givePermissionTo('orders.index');

        return $user;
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
            'card_token' => 'CARD-TOKEN-COUPON',
            'payment_method_id' => 'master',
            'installments' => 1,
        ], $overrides);
    }
}
