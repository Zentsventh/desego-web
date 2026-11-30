<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $isRestaurantCopy ? 'Nuevo pedido' : 'Pedido recibido' }} {{ $order['order_number'] }}</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#172033;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">
        {{ $isRestaurantCopy ? 'Nuevo pedido recibido' : 'Recibimos tu pedido' }} {{ $order['order_number'] }}.
    </div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f1f5f9;padding:28px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:16px;overflow:hidden;">
                    <tr>
                        <td style="padding:28px 32px;background:#073b74;color:#ffffff;">
                            <div style="font-size:12px;letter-spacing:2px;font-weight:bold;color:#b8d7ff;">DESEGO CEVICHERÍA</div>
                            <h1 style="margin:12px 0 6px;font-size:25px;line-height:1.25;">
                                {{ $isRestaurantCopy ? 'Nuevo pedido recibido' : '¡Gracias por tu pedido!' }}
                            </h1>
                            <p style="margin:0;color:#e3efff;font-size:14px;">{{ $isRestaurantCopy ? 'Se registró una compra en la tienda web.' : 'Ya recibimos tu solicitud y el restaurante comenzará a coordinarla.' }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:26px 32px 8px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td>
                                        <div style="font-size:12px;color:#64748b;">NÚMERO DE PEDIDO</div>
                                        <div style="font-size:21px;font-weight:bold;color:#073b74;margin-top:4px;">{{ $order['order_number'] }}</div>
                                    </td>
                                    <td align="right">
                                        <span style="display:inline-block;padding:8px 12px;border-radius:20px;background:#eaf3ff;color:#124b87;font-size:12px;font-weight:bold;">{{ strtoupper($order['requested_document_type']) }}</span>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:18px 0 0;font-size:14px;line-height:1.6;">Hola {{ $order['customer_name'] }},</p>
                            <p style="margin:6px 0 0;font-size:14px;line-height:1.6;color:#475569;">{{ $isRestaurantCopy ? 'Estos son los datos del pedido para que puedas atenderlo.' : 'Te enviamos el resumen de tu pedido.' }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:20px 32px 8px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;">
                                <thead>
                                    <tr>
                                        <th align="left" style="padding:10px 0;border-bottom:1px solid #e2e8f0;font-size:12px;color:#64748b;">PRODUCTO</th>
                                        <th align="center" style="padding:10px 4px;border-bottom:1px solid #e2e8f0;font-size:12px;color:#64748b;">CANT.</th>
                                        <th align="right" style="padding:10px 0;border-bottom:1px solid #e2e8f0;font-size:12px;color:#64748b;">IMPORTE</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($order['items'] as $item)
                                        <tr>
                                            <td style="padding:12px 8px 12px 0;border-bottom:1px solid #f1f5f9;font-size:14px;">
                                                <strong>{{ $item['name'] }}</strong>
                                                @if ($item['options'] !== '')
                                                    <div style="margin-top:3px;font-size:12px;color:#64748b;">{{ $item['options'] }}</div>
                                                @endif
                                            </td>
                                            <td align="center" style="padding:12px 4px;border-bottom:1px solid #f1f5f9;font-size:14px;">{{ $item['quantity'] }}</td>
                                            <td align="right" style="padding:12px 0;border-bottom:1px solid #f1f5f9;font-size:14px;">S/ {{ number_format($item['line_total'], 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 32px 8px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size:14px;line-height:1.8;">
                                <tr><td style="color:#64748b;">Subtotal</td><td align="right">S/ {{ number_format($order['subtotal'], 2) }}</td></tr>
                                @if ($order['discount'] > 0)
                                    <tr><td style="color:#64748b;">Descuento</td><td align="right">− S/ {{ number_format($order['discount'], 2) }}</td></tr>
                                @endif
                                @if ($order['delivery_fee'] > 0)
                                    <tr><td style="color:#64748b;">Delivery</td><td align="right">S/ {{ number_format($order['delivery_fee'], 2) }}</td></tr>
                                @endif
                                <tr><td style="padding-top:8px;border-top:1px solid #cbd5e1;font-size:17px;font-weight:bold;">Total</td><td align="right" style="padding-top:8px;border-top:1px solid #cbd5e1;font-size:17px;font-weight:bold;color:#073b74;">S/ {{ number_format($order['total'], 2) }}</td></tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:18px 32px 26px;">
                            <div style="padding:16px;border-radius:10px;background:#f8fafc;font-size:13px;line-height:1.7;">
                                <strong>Entrega:</strong> {{ $order['order_type'] === 'Mesa' ? 'Consumo en local' : $order['order_type'] }}@if ($order['table_label'] !== '') · Mesa {{ $order['table_label'] }}@endif<br>
                                @if ($order['address'] !== '')<strong>Dirección:</strong> {{ $order['address'] }}<br>@endif
                                <strong>Pago:</strong> {{ $order['payment_preference'] }}<br>
                                <strong>Comprobante solicitado:</strong> {{ strtoupper($order['requested_document_type']) }}
                                @if ($order['notes'] !== '')<br><strong>Indicaciones:</strong> {{ $order['notes'] }}@endif
                            </div>
                            <p style="margin:16px 0 0;font-size:12px;line-height:1.6;color:#64748b;">Este correo confirma la recepción del pedido. El comprobante tributario se enviará cuando esté habilitada su emisión.</p>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:18px 24px;background:#f8fafc;font-size:11px;color:#64748b;">DESEGO CEVICHERÍA · Huaycán, Ate</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
