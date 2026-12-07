<?php

namespace Tests\Feature;

use App\Models\OnlineOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OnlineOrderDeepLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_outside_the_first_page_is_included_for_deep_links(): void
    {
        $user = $this->authorizedUser();

        $old = $this->makeOrder('100001', now()->subDays(5));

        foreach (range(1, 16) as $index) {
            $this->makeOrder('20'.str_pad((string) $index, 4, '0', STR_PAD_LEFT), now()->subMinutes($index));
        }

        $this->actingAs($user)
            ->get(route('online-orders.index', ['order' => $old->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OnlineOrders/Index')
                ->where('initialOrderId', $old->id)
                ->where('orders.data.0.id', $old->id)
                ->has('orders.data', 16));
    }

    public function test_first_page_has_no_duplicates_when_the_linked_order_is_already_listed(): void
    {
        $user = $this->authorizedUser();

        $order = $this->makeOrder('100001', now()->subMinute());

        $this->actingAs($user)
            ->get(route('online-orders.index', ['order' => $order->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('initialOrderId', $order->id)
                ->has('orders.data', 1)
                ->where('orders.data.0.id', $order->id));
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

    private function makeOrder(string $folio, $createdAt): OnlineOrder
    {
        $order = OnlineOrder::create([
            'folio' => $folio,
            'reference' => (string) Str::uuid(),
            'customer_name' => 'Cliente '.$folio,
            'customer_phone' => '3312345678',
            'shipping_address' => [],
            'subtotal' => 100,
            'shipping_cost' => 0,
            'total' => 100,
            'status' => 'pending',
        ]);

        $order->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->saveQuietly();

        return $order;
    }
}
