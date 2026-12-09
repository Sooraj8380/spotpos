<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Order Receipt - {{ $order->order_number }}</title>
    <style>
        body { font-family: 'Courier New', Courier, monospace; width: 320px; margin: 16px auto; color: #111; font-size: 12px; }
        .center { text-align: center; }
        .bold { font-weight: bold; }
        .line { border-top: 1px dashed #333; margin: 8px 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 3px 0; font-size: 12px; }
        .right { text-align: right; }
        .token-box { border: 2px solid #111; padding: 6px; margin: 8px 0; text-align: center; font-size: 20px; font-weight: bold; }
        @media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 12px; text-align: center;">
        <button onclick="window.print()" style="padding: 6px 14px; cursor: pointer;">Print Receipt</button>
    </div>

    <div class="center bold" style="font-size: 15px;">{{ strtoupper($shop['name']) }}</div>
    @if ($order->event)
        <div class="center bold">{{ $order->event->name }} — {{ $order->event->place }}</div>
    @endif
    @if ($shop['address'])<div class="center">{{ $shop['address'] }}</div>@endif
    @if ($shop['phone'])<div class="center">Tel: {{ $shop['phone'] }}</div>@endif
    @if ($shop['gstin'])<div class="center">GSTIN: {{ $shop['gstin'] }}</div>@endif

    @if ($order->token_number)
        <div class="token-box">TOKEN: {{ $order->token_number }}</div>
    @endif

    <div class="line"></div>
    @if ($order->event)
        <div>Event: {{ $order->event->name }} ({{ $order->event->code }})</div>
    @endif
    <div>Order: <span class="bold">{{ $order->order_number }}</span></div>
    <div>Date : {{ $order->ordered_at->format('d M Y, h:i A') }}</div>
    <div>Cust : {{ $order->customer_name }} ({{ $order->customer_mobile }})</div>
    <div class="line"></div>

    <table>
        <thead>
            <tr>
                <th align="left">Item</th>
                <th class="right">Qty</th>
                <th class="right">Amt</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->items as $item)
                <tr>
                    <td>{{ $item->product_name }}</td>
                    <td class="right">{{ $item->quantity }}</td>
                    <td class="right">{{ number_format((float) $item->line_total, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="line"></div>
    <table>
        <tr><td>Subtotal</td><td class="right">{{ number_format((float) $order->subtotal, 2) }}</td></tr>
        <tr><td>Discount</td><td class="right">-{{ number_format((float) $order->discount_amount, 2) }}</td></tr>
        <tr><td>GST</td><td class="right">{{ number_format((float) $order->gst_amount, 2) }}</td></tr>
        <tr class="bold" style="font-size: 14px;"><td>TOTAL</td><td class="right">INR {{ number_format((float) $order->total_amount, 2) }}</td></tr>
    </table>
    <div class="line"></div>
    <div class="center">Payment: {{ strtoupper($order->payment_status) }}</div>
    <div class="center" style="margin-top: 8px;">Thank you! Please collect at counter.</div>
</body>
</html>
