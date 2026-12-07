<?php

namespace Tests\Feature;

use App\Models\OnlineOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardOnlineOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_exposes_online_orders_summary_and_latest_orders(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $paidToday = $this->makeOrder('100001', 'paid', 350, now()->subMinutes(5), now()->subMinutes(5));
        $pendingToday = $this->makeOrder('100002', 'pending', 100, now(), null);

        foreach (range(1, 4) as $index) {
            $this->makeOrder(
                '90'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                'paid',
                50,
                now()->subMonths(2),
                now()->subMonths(2)
            );
        }

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('onlineStats.orders_today', 2)
                ->where('onlineStats.pending_payment', 1)
                ->where('onlineStats.paid_today', fn ($value) => (float) $value === 350.0)
                ->where('onlineStats.paid_month', fn ($value) => (float) $value === 350.0)
                ->has('recentOnlineOrders', 5)
                ->where('recentOnlineOrders.0.id', $pendingToday->id)
                ->where('recentOnlineOrders.0.folio', '100002')
                ->where('recentOnlineOrders.1.id', $paidToday->id));
    }

    private function makeOrder(string $folio, string $status, float $total, $createdAt, $paidAt): OnlineOrder
    {
        $order = OnlineOrder::create([
            'folio' => $folio,
            'reference' => (string) Str::uuid(),
            'customer_name' => 'Cliente '.$folio,
            'customer_phone' => '3312345678',
            'shipping_address' => [],
            'subtotal' => $total,
            'shipping_cost' => 0,
            'total' => $total,
            'status' => $status,
            'paid_at' => $paidAt,
        ]);

        $order->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->saveQuietly();

        return $order;
    }
}
