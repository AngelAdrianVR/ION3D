<?php

namespace Tests\Feature;

use App\Models\OnlineOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrderTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_matching_orders_are_paginated_ten_per_page(): void
    {
        foreach (range(1, 23) as $index) {
            $this->createOrder($index);
        }

        $this->get(route('tracking.index', ['q' => 'cliente@example.com']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tracking/Index')
                ->where('orders.total', 23)
                ->where('orders.per_page', 10)
                ->where('orders.current_page', 1)
                ->has('orders.data', 10));

        $this->get(route('tracking.index', ['q' => 'cliente@example.com', 'page' => 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.total', 23)
                ->where('orders.current_page', 2)
                ->has('orders.data', 10));

        $this->get(route('tracking.index', ['q' => 'cliente@example.com', 'page' => 3]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.total', 23)
                ->where('orders.current_page', 3)
                ->has('orders.data', 3));
    }

    private function createOrder(int $index): OnlineOrder
    {
        return OnlineOrder::create([
            'folio' => str_pad((string) (10000 + $index), 5, '0', STR_PAD_LEFT),
            'reference' => (string) Str::uuid(),
            'customer_name' => 'Cliente '.$index,
            'customer_phone' => '3312345678',
            'customer_email' => 'cliente@example.com',
            'shipping_address' => [],
            'subtotal' => 100,
            'shipping_cost' => 0,
            'total' => 100,
            'status' => 'pending',
        ]);
    }
}
