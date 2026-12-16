@php
    $paperWidth = (int) ($printerConfig['paper_width'] ?? 80) <= 58 ? 58 : 80;
    $contentWidthMm = $paperWidth === 58 ? 48 : 72;
    $currency = $currencySymbol ?? '₹';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Receipt - {{ $order->order_number }}</title>
    @if (! empty($appFaviconUrl))
        <link rel="icon" type="image/png" href="{{ $appFaviconUrl }}">
    @endif
    <style>
        @page {
            size: {{ $paperWidth }}mm auto;
            margin: 0;
        }

        * {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            padding: 0;
            background: #f1f5f9;
            color: #000;
            font-family: 'Consolas', 'Courier New', 'Segoe UI', monospace;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .no-print {
            margin: 12px 0 4px;
            text-align: center;
            font-family: 'Segoe UI', Arial, sans-serif;
        }

        .no-print-btn {
            background: #0f172a;
            color: #fff;
            border: 0;
            border-radius: 6px;
            padding: 8px 16px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
        }

        .ticket {
            width: {{ $contentWidthMm }}mm;
            max-width: 100%;
            margin: 10px auto 20px;
            background: #fff;
            padding: {{ $paperWidth === 58 ? '2.5mm 1.5mm 5mm' : '3mm 2mm 6mm' }};
            font-size: {{ $paperWidth === 58 ? '10.5px' : '11.5px' }};
            line-height: 1.35;
            color: #000;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
        }

        .center { text-align: center; }
        .bold { font-weight: 700; }
        .line { border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 2.5px 0; font-size: inherit; vertical-align: top; }
        .right { text-align: right; white-space: nowrap; }
        .token-box {
            border: 2px solid #000;
            padding: 6px;
            margin: 6px 0;
            text-align: center;
            font-size: {{ $paperWidth === 58 ? '18px' : '22px' }};
            font-weight: 700;
        }

        @media print {
            html, body {
                width: {{ $paperWidth }}mm;
                background: #fff !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .no-print { display: none !important; }
            .ticket {
                width: {{ $contentWidthMm }}mm;
                margin: 0 auto !important;
                box-shadow: none !important;
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button type="button" class="no-print-btn" onclick="window.print()">Print Receipt ({{ $paperWidth }}mm)</button>
    </div>

    <div class="ticket">
        <div class="center bold" style="font-size: 14px;">{{ strtoupper($shop['name']) }}</div>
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
            <div><span class="bold">Event:</span> {{ $order->event->name }} ({{ $order->event->code }})</div>
        @endif
        <div><span class="bold">Order:</span> {{ $order->order_number }}</div>
        <div><span class="bold">Date :</span> {{ $order->ordered_at->format('d M Y, h:i A') }}</div>
        <div><span class="bold">Cust :</span> {{ $order->customer_name }} ({{ $order->customer_mobile }})</div>
        <div class="line"></div>

        <table>
            <thead>
                <tr style="border-bottom: 1px dashed #000;">
                    <th align="left">Item</th>
                    <th class="right">Qty</th>
                    <th class="right">Amt</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td style="padding-right: 4px; word-break: break-word;">{{ $item->product_name }}</td>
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
            <tr class="bold" style="font-size: 13px;"><td>TOTAL</td><td class="right">{{ $currency }}{{ number_format((float) $order->total_amount, 2) }}</td></tr>
        </table>
        <div class="line"></div>
        <div class="center bold">Payment: {{ strtoupper($order->payment_status === 'success' ? 'PAID' : $order->payment_status) }}</div>
        <div class="center" style="margin-top: 6px;">Thank you! Please collect at counter.</div>
    </div>
</body>
</html>
