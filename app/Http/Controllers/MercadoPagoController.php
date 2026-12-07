<?php

namespace App\Http\Controllers;

use App\Models\OnlineOrder;
use App\Services\MercadoPagoService;
use Illuminate\Http\Request;

class MercadoPagoController extends Controller
{
    /**
     * Recibe las notificaciones (webhooks) de Mercado Pago.
     */
    public function webhook(Request $request, MercadoPagoService $mercadoPago)
    {
        $type = $request->input('type') ?? $request->input('topic');

        if (! in_array($type, ['payment', 'order'], true)) {
            return response()->json(['received' => true]);
        }

        $resourceId = $request->input('data.id') ?? $request->input('id');

        if (! $resourceId) {
            return response()->json(['received' => true]);
        }

        $payment = $type === 'order'
            ? $mercadoPago->getOrder($resourceId)
            : $mercadoPago->getPayment($resourceId);

        if (! $payment) {
            return response()->json(['received' => true]);
        }

        $reference = $payment['external_reference'] ?? null;
        $order = $reference ? OnlineOrder::where('reference', $reference)->first() : null;

        if ($order) {
            $mercadoPago->applyPaymentStatus($order, $payment);
        }

        return response()->json(['received' => true]);
    }
}
