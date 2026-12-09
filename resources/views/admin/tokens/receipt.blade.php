<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Token Ticket - {{ $token->token_number }}</title>
    <style>
        body { font-family: 'Courier New', Courier, monospace; width: 280px; margin: 16px auto; color: #111; font-size: 12px; }
        .center { text-align: center; }
        .line { border-top: 1px dashed #333; margin: 8px 0; }
        .token { font-size: 32px; font-weight: bold; border: 2px solid #111; padding: 8px; margin: 8px 0; text-align: center; }
        @media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="no-print center" style="margin-bottom: 10px;">
        <button onclick="window.print()" style="padding: 6px 14px; cursor: pointer;">Print Token</button>
    </div>
    <div class="center" style="font-weight: bold; font-size: 14px;">{{ strtoupper($shopName) }}</div>
    @if ($token->event)
        <div class="center" style="font-weight: bold; font-size: 12px; margin-top: 2px;">{{ strtoupper($token->event->place) }} ({{ $token->event->code }})</div>
    @endif
    <div class="center">ORDER TOKEN</div>
    <div class="token">{{ $token->token_number }}</div>
    <div class="line"></div>
    @if ($token->event)
        <div>Event: {{ $token->event->name }}</div>
        <div>City : {{ $token->event->place }}</div>
    @endif
    <div>Order: {{ $order->order_number }}</div>
    <div>Customer: {{ $order->customer_name }}</div>
    <div>Issued: {{ $token->issued_at->format('d M Y, h:i A') }}</div>
    <div class="line"></div>
    @foreach ($order->items as $item)
        <div style="display: flex; justify-content: space-between;">
            <span>{{ $item->product_name }}</span>
            <span>x{{ $item->quantity }}</span>
        </div>
    @endforeach
    <div class="line"></div>
    <div class="center">Please collect your order at the counter.</div>
    @if (request()->boolean('autoprint'))
        <script>
            if (window.self === window.top) {
                window.addEventListener('load', function () {
                    window.print();
                });
            }
        </script>
    @endif
</body>
</html>
