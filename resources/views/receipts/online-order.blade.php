<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Comprobante {{ $order->folio }}</title>
    <style>
        @page {
            margin: 40px;
        }

        * {
            margin: 0;
            padding: 0;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10px;
            color: #334155;
            line-height: 1.45;
        }

        .watermark {
            position: fixed;
            top: 285px;
            left: 105px;
            width: 400px;
            opacity: 0.08;
        }

        .watermark img {
            width: 400px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .muted {
            color: #94a3b8;
        }

        .brand-name {
            font-size: 17px;
            font-weight: bold;
            letter-spacing: 2px;
            color: #2f4b59;
        }

        .brand-tag {
            font-size: 7.5px;
            letter-spacing: 2.5px;
            text-transform: uppercase;
            color: #94a3b8;
            margin-top: 2px;
        }

        .doc-title {
            font-size: 16px;
            font-weight: bold;
            color: #2f4b59;
            letter-spacing: 0.4px;
        }

        .doc-meta {
            font-size: 9px;
            color: #64748b;
            margin-top: 3px;
        }

        .folio {
            font-size: 12px;
            font-weight: bold;
            color: #2f4b59;
            letter-spacing: 1px;
        }

        .accent-line {
            height: 3px;
            background: #2f4b59;
            margin: 18px 0 20px;
            border-radius: 2px;
        }

        .status-pill {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 1px;
        }

        .section-label {
            font-size: 7.5px;
            font-weight: bold;
            letter-spacing: 1.6px;
            text-transform: uppercase;
            color: #94a3b8;
            margin-bottom: 7px;
        }

        .card {
            background: #f8fafc;
            border: 1px solid #eef2f7;
            border-radius: 10px;
            padding: 12px 14px;
        }

        .card-title {
            font-size: 10.5px;
            font-weight: bold;
            color: #1e293b;
        }

        .card-line {
            font-size: 9px;
            color: #64748b;
            margin-top: 2px;
        }

        .spacer {
            height: 18px;
        }

        .items thead th {
            text-align: left;
            font-size: 7.5px;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            color: #64748b;
            background: #f5f7fa;
            border-top: 1px solid #eef2f7;
            border-bottom: 1px solid #e2e8f0;
            padding: 8px 9px;
        }

        .items tbody td {
            padding: 9px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 9.5px;
            vertical-align: top;
        }

        .items .num {
            text-align: right;
            white-space: nowrap;
        }

        .item-name {
            font-weight: bold;
            color: #1e293b;
            font-size: 10px;
        }

        .item-sku {
            font-size: 8px;
            color: #94a3b8;
            margin-top: 1px;
        }

        .items .product-cell {
            width: 100%;
        }

        .items .product-cell td {
            padding: 0;
            border: 0;
            vertical-align: middle;
        }

        .items .product-thumb {
            width: 38px;
            padding-right: 7px !important;
        }

        .items .product-thumb img {
            width: 32px;
            height: 32px;
            border-radius: 4px;
        }

        .totals-table {
            width: 260px;
            margin-left: auto;
        }

        .totals-table td {
            padding: 4px 0;
            font-size: 9.5px;
            color: #64748b;
        }

        .totals-table td.value {
            text-align: right;
            font-weight: bold;
            color: #334155;
        }

        .totals-table tr.grand td {
            padding-top: 9px;
        }

        .total-box {
            background: #2f4b59;
            border-radius: 10px;
            padding: 11px 14px;
            color: #ffffff;
        }

        .total-box td {
            padding: 0;
            color: #ffffff;
        }

        .total-label {
            font-size: 8px;
            letter-spacing: 1.6px;
            text-transform: uppercase;
            color: #cbd5e1;
        }

        .total-value {
            font-size: 16px;
            font-weight: bold;
            text-align: right;
            white-space: nowrap;
        }

        .payment-grid td {
            width: 33.33%;
            padding: 0 6px;
            vertical-align: top;
        }

        .payment-grid .value {
            font-size: 10px;
            font-weight: bold;
            color: #1e293b;
            margin-top: 2px;
        }

        .footer {
            margin-top: 22px;
            padding-top: 14px;
            border-top: 1px solid #eef2f7;
            text-align: center;
        }

        .footer-main {
            font-size: 9.5px;
            font-weight: bold;
            color: #2f4b59;
        }

        .footer-sub {
            font-size: 8px;
            color: #94a3b8;
            margin-top: 3px;
            line-height: 1.6;
        }
    </style>
</head>
<body>
    <div class="watermark">
        <img src="{{ $watermark }}" alt="">
    </div>

    <table>
        <tr>
            <td style="width: 55%; vertical-align: top;">
                <table>
                    <tr>
                        <td style="width: 62px; vertical-align: middle;">
                            <img src="{{ $logo }}" style="width: 56px;" alt="NODO">
                        </td>
                        <td style="vertical-align: middle;">
                            <div class="brand-name">NODO</div>
                            <div class="brand-tag">Tienda en línea</div>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="width: 45%; vertical-align: top; text-align: right;">
                <div class="doc-title">Comprobante de pago</div>
                <div class="doc-meta">Folio <span class="folio">#{{ $order->folio }}</span></div>
                <div class="doc-meta">Emitido el {{ $issuedAt }}</div>
                <div style="margin-top: 7px;">
                    <span class="status-pill" style="background: {{ $status['bg'] }}; color: {{ $status['color'] }}; border: 1px solid {{ $status['border'] }};">
                        {{ $status['label'] }}
                    </span>
                </div>
            </td>
        </tr>
    </table>

    <div class="accent-line"></div>

    <table>
        <tr>
            <td style="width: 50%; padding-right: 9px; vertical-align: top;">
                <div class="section-label">Cliente</div>
                <div class="card">
                    <div class="card-title">{{ $order->customer_name }}</div>
                    <div class="card-line">{{ $order->customer_phone }}</div>
                    @if ($order->customer_email)
                        <div class="card-line">{{ $order->customer_email }}</div>
                    @endif
                </div>
            </td>
            <td style="width: 50%; padding-left: 9px; vertical-align: top;">
                <div class="section-label">Entrega</div>
                <div class="card">
                    <div class="card-line" style="margin-top: 0;">{{ $address ?: 'Sin dirección registrada' }}</div>
                    @if ($order->notes)
                        <div class="card-line" style="margin-top: 5px; font-style: italic;">{{ $order->notes }}</div>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    <div class="spacer"></div>

    <div class="section-label">Detalle de compra</div>
    <table class="items">
        <thead>
            <tr>
                <th style="width: 56%;">Producto</th>
                <th style="width: 10%; text-align: center;">Cant.</th>
                <th style="width: 17%; text-align: right;">Precio</th>
                <th style="width: 17%; text-align: right;">Importe</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->items as $item)
                <tr>
                    <td>
                        <table class="product-cell">
                            <tr>
                                @if (! empty($itemImages[$item->id] ?? null))
                                    <td class="product-thumb">
                                        <img src="{{ $itemImages[$item->id] }}" alt="{{ $item->name }}">
                                    </td>
                                @endif
                                <td>
                                    <div class="item-name">{{ $item->name }}</div>
                                    @if ($item->sku)
                                        <div class="item-sku">SKU {{ $item->sku }}</div>
                                    @endif
                                </td>
                            </tr>
                        </table>
                    </td>
                    <td class="num" style="text-align: center;">{{ $item->quantity }}</td>
                    <td class="num">${{ number_format((float) $item->unit_price, 2) }}</td>
                    <td class="num">${{ number_format((float) $item->unit_price * $item->quantity, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="spacer"></div>

    <table>
        <tr>
            <td style="width: 48%; vertical-align: top;">
                <div class="section-label">Información del pago</div>
                <table class="payment-grid">
                    <tr>
                        <td style="padding-left: 0;">
                            <div class="muted" style="font-size: 8px;">Método</div>
                            <div class="value">{{ $paymentMethod }}</div>
                        </td>
                        <td>
                            <div class="muted" style="font-size: 8px;">Estado</div>
                            <div class="value" style="color: {{ $status['color'] }};">{{ $status['label'] }}</div>
                        </td>
                        <td>
                            <div class="muted" style="font-size: 8px;">Fecha</div>
                            <div class="value">{{ $paidAt }}</div>
                        </td>
                    </tr>
                </table>

                @if (! empty($order->coupons))
                    <div class="card-line" style="margin-top: 10px;">
                        Cupones aplicados:
                        {{ collect($order->coupons)->pluck('code')->filter()->implode(', ') }}
                    </div>
                @endif
            </td>
            <td style="width: 52%; vertical-align: top; padding-left: 18px;">
                <table class="totals-table">
                    <tr>
                        <td>Subtotal</td>
                        <td class="value">${{ number_format((float) $order->subtotal, 2) }}</td>
                    </tr>
                    @if ((float) $order->discount_total > 0)
                        <tr>
                            <td>Descuento</td>
                            <td class="value" style="color: #0f9d58;">-${{ number_format((float) $order->discount_total, 2) }}</td>
                        </tr>
                    @endif
                    @if ((float) $order->shipping_cost > 0)
                        <tr>
                            <td>Envío</td>
                            <td class="value">${{ number_format((float) $order->shipping_cost, 2) }}</td>
                        </tr>
                    @endif
                    <tr class="grand">
                        <td colspan="2" style="padding-top: 9px;">
                            <div class="total-box">
                                <table>
                                    <tr>
                                        <td class="total-label">{{ $order->status === 'paid' ? 'Total pagado' : 'Total del pedido' }}<br>MXN</td>
                                        <td class="total-value">${{ number_format((float) $order->total, 2) }}</td>
                                    </tr>
                                </table>
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="footer">
        <div class="footer-main">Gracias por confiar en NODO</div>
        <div class="footer-sub">
            contacto@nodo.com &nbsp;·&nbsp; +52 33 4324 9116 &nbsp;·&nbsp; nodo.com<br>
            Este comprobante se genera automáticamente y no requiere firma.
        </div>
    </div>
</body>
</html>
