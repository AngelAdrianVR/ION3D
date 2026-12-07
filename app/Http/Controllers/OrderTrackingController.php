<?php

namespace App\Http\Controllers;

use App\Models\OnlineOrder;
use Illuminate\Http\Request;
use Inertia\Inertia;

class OrderTrackingController extends Controller
{
    private const CONTACT = [
        'phone' => '+52 33 4324 9116',
        'phone_link' => 'tel:+523343249116',
        'email' => 'contacto@nodo.com',
        'whatsapp' => '5213343249116',
    ];

    /**
     * Página pública para rastrear pedidos por folio, teléfono o correo.
     */
    public function index(Request $request)
    {
        $query = trim((string) $request->input('q', ''));
        $orders = collect();

        if ($query !== '') {
            $digits = preg_replace('/\D+/', '', $query);
            $normalizedPhone = "REPLACE(REPLACE(REPLACE(REPLACE(customer_phone, ' ', ''), '-', ''), '+', ''), '.', '')";

            $orders = OnlineOrder::with('items')
                ->where(function ($builder) use ($query, $digits, $normalizedPhone) {
                    $builder->where('folio', $query)
                        ->orWhere('customer_email', $query)
                        ->orWhere('customer_phone', $query);

                    if ($digits !== '') {
                        $builder->orWhereRaw("{$normalizedPhone} = ?", [$digits]);

                        if (strlen($digits) === 10) {
                            $builder->orWhereRaw("{$normalizedPhone} = ?", ['52'.$digits]);
                        }

                        if (strlen($digits) === 12 && str_starts_with($digits, '52')) {
                            $builder->orWhereRaw("{$normalizedPhone} = ?", [substr($digits, 2)]);
                        }

                        if (strlen($digits) === 13 && str_starts_with($digits, '521')) {
                            $builder->orWhereRaw("{$normalizedPhone} = ?", [substr($digits, 1)]);
                            $builder->orWhereRaw("{$normalizedPhone} = ?", [substr($digits, 3)]);
                        }
                    }
                })
                ->latest('created_at')
                ->orderByDesc('id')
                ->paginate(10)
                ->withQueryString();

            $orders->through(fn (OnlineOrder $order) => $this->trackingPayload($order));
        }

        return Inertia::render('Tracking/Index', [
            'query' => $query,
            'orders' => $orders,
            'contact' => self::CONTACT,
        ]);
    }

    private function trackingPayload(OnlineOrder $order): array
    {
        return [
            'folio' => $order->folio,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'customer_email' => $order->customer_email,
            'shipping_address' => $order->shipping_address,
            'notes' => $order->notes,
            'total' => (float) $order->total,
            'status' => $order->status,
            'is_test' => (bool) $order->is_test,
            'fulfillment_status' => $order->fulfillment_status,
            'fulfillment_status_label' => $order->fulfillmentStatusLabel(),
            'payment_received_at' => $order->payment_received_at?->toIso8601String(),
            'in_process_at' => $order->in_process_at?->toIso8601String(),
            'ready_at' => $order->ready_at?->toIso8601String(),
            'shipped_at' => $order->shipped_at?->toIso8601String(),
            'delivered_at' => $order->delivered_at?->toIso8601String(),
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
