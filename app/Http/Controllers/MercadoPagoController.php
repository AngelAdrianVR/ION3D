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

        if ($type !== 'payment') {
            return response()->json(['received' => true]);
        }

        $paymentId = $request->input('data.id') ?? $request->input('id');

        if (! $paymentId) {
            return response()->json(['received' => true]);
        }

        $payment = $mercadoPago->getPayment($paymentId);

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
