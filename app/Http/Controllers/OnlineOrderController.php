<?php

namespace App\Http\Controllers;

use App\Models\OnlineOrder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class OnlineOrderController extends Controller
{
    /**
     * Listado de pedidos realizados desde la tienda en línea.
     */
    public function index(Request $request)
    {
        $orders = OnlineOrder::with(['items', 'statusUpdatedBy'])
            ->orderByDesc('created_at')
            ->paginate(15)
            ->through(fn (OnlineOrder $order) => $this->orderPayload($order));

        $initialOrderId = $request->integer('order') ?: null;

        if ($initialOrderId && ! $orders->getCollection()->contains('id', $initialOrderId)) {
            $highlighted = OnlineOrder::with(['items', 'statusUpdatedBy'])->find($initialOrderId);

            if ($highlighted) {
                $orders->setCollection(
                    collect([$this->orderPayload($highlighted)])->concat($orders->getCollection())
                );
            }
        }

        return Inertia::render('OnlineOrders/Index', [
            'orders' => $orders,
            'initialOrderId' => $initialOrderId,
        ]);
    }

    /**
     * Actualiza el estado de cumplimiento del pedido.
     */
    public function updateStatus(Request $request, OnlineOrder $order)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(OnlineOrder::FULFILLMENT_STATUSES))],
        ]);

        if (! $order->isPaid()) {
            return back()->withErrors([
                'status' => 'El pago del pedido aún no está confirmado.',
            ]);
        }

        $statuses = array_keys(OnlineOrder::FULFILLMENT_STATUSES);
        $newIndex = array_search($data['status'], $statuses, true);
        $updates = [
            'fulfillment_status' => $data['status'],
            'status_updated_at' => now(),
            'status_updated_by' => $request->user()?->id,
        ];

        foreach ($statuses as $index => $status) {
            $column = OnlineOrder::FULFILLMENT_TIMESTAMPS[$status];

            if ($index < $newIndex && ! $order->{$column}) {
                $updates[$column] = now();
            }

            if ($index > $newIndex) {
                $updates[$column] = null;
            }
        }

        $updates[OnlineOrder::FULFILLMENT_TIMESTAMPS[$data['status']]] = now();

        $order->update($updates);

        return back()->with('success', 'Estado del pedido actualizado correctamente.');
    }

    private function orderPayload(OnlineOrder $order): array
    {
        return [
            'id' => $order->id,
            'folio' => $order->folio,
            'reference' => $order->reference,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'customer_email' => $order->customer_email,
            'shipping_address' => $order->shipping_address,
            'notes' => $order->notes,
            'subtotal' => (float) $order->subtotal,
            'shipping_cost' => (float) $order->shipping_cost,
            'total' => (float) $order->total,
            'status' => $order->status,
            'is_test' => (bool) $order->is_test,
            'payment_method' => $order->payment_method,
            'mp_order_id' => $order->mp_order_id,
            'mp_payment_id' => $order->mp_payment_id,
            'fulfillment_status' => $order->fulfillment_status,
            'fulfillment_status_label' => $order->fulfillmentStatusLabel(),
            'payment_received_at' => $order->payment_received_at?->toIso8601String(),
            'in_process_at' => $order->in_process_at?->toIso8601String(),
            'ready_at' => $order->ready_at?->toIso8601String(),
            'shipped_at' => $order->shipped_at?->toIso8601String(),
            'delivered_at' => $order->delivered_at?->toIso8601String(),
            'status_updated_at' => $order->status_updated_at?->toIso8601String(),
            'status_updated_by_name' => $order->statusUpdatedBy?->name,
            'created_at' => $order->created_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'name' => $item->name,
                'sku' => $item->sku,
                'image_url' => $item->image_url,
                'unit_price' => (float) $item->unit_price,
                'quantity' => $item->quantity,
            ])->values(),
        ];
    }
}
