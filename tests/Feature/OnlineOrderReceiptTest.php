<?php

namespace Tests\Feature;

use App\Models\OnlineOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class OnlineOrderReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_pdf_can_be_downloaded_by_folio(): void
    {
        $order = $this->createOrder();

        $response = $this->get(route('checkout.receipt', $order->folio));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');

        $this->assertStringContainsString(
            'attachment; filename=comprobante-'.$order->folio.'.pdf',
            $response->headers->get('content-disposition')
        );
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_receipt_pdf_can_be_downloaded_by_reference(): void
    {
        $order = $this->createOrder();

        $this->get(route('checkout.receipt', $order->reference))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_receipt_pdf_can_be_streamed_inline_for_printing(): void
    {
        $order = $this->createOrder();

        $response = $this->get(route('checkout.receipt', $order->folio).'?inline=1')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertStringContainsString('inline;', $response->headers->get('content-disposition'));
    }

    public function test_receipt_pdf_renders_a_local_product_thumbnail(): void
    {
        Storage::fake('public');

        $imagePath = 'receipt-test/product.jpg';
        Storage::disk('public')->put($imagePath, file_get_contents(public_path('images/orion-logo-cromo.jpg')));

        $order = $this->createOrder();
        $order->items()->firstOrFail()->update([
            'image_url' => url('/storage/'.$imagePath),
        ]);

        $this->get(route('checkout.receipt', $order->folio))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_receipt_returns_not_found_for_unknown_reference(): void
    {
        $this->get(route('checkout.receipt', '00000'))->assertNotFound();
    }

    private function createOrder(array $overrides = []): OnlineOrder
    {
        $order = OnlineOrder::create(array_merge([
            'folio' => '12345',
            'reference' => (string) Str::uuid(),
            'customer_name' => 'Cliente Prueba',
            'customer_phone' => '3312345678',
            'customer_email' => 'cliente@example.com',
            'shipping_address' => [
                'street' => 'Av. Prueba',
                'exterior_number' => '123',
                'interior_number' => null,
                'colonia' => 'Centro',
                'postal_code' => '44100',
                'city' => 'Guadalajara',
                'state' => 'Jalisco',
            ],
            'notes' => null,
            'subtotal' => 200,
            'discount_total' => 20,
            'coupons' => [['code' => 'TEST10']],
            'shipping_cost' => 0,
            'total' => 180,
            'status' => 'paid',
            'payment_method' => 'card',
            'paid_at' => now(),
        ], $overrides));

        $order->items()->create([
            'name' => 'Producto de prueba',
            'sku' => 'TEST-1',
            'unit_price' => 100,
            'quantity' => 2,
        ]);

        return $order;
    }
}
