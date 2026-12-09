@php
    $paperWidth = (int) ($printerConfig['paper_width'] ?? 80) <= 58 ? 58 : 80;
    $contentWidthMm = $paperWidth === 58 ? 48 : 72;
    $isReprint = request()->boolean('reprint') || ($token->printed_count ?? 0) > 0;
    $currency = $currencySymbol ?? '₹';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Token Ticket - {{ $token->token_number }}</title>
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
            text-align: center;
            padding: 12px 10px 4px;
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

        .no-print-meta {
            font-size: 11px;
            color: #475569;
            margin-top: 6px;
        }

        .ticket {
            width: {{ $contentWidthMm }}mm;
            max-width: 100%;
            margin: 10px auto 20px;
            background: #fff;
            padding: {{ $paperWidth === 58 ? '2.5mm 1.5mm 9mm' : '3mm 2mm 11mm' }};
            font-size: {{ $paperWidth === 58 ? '11px' : '12px' }};
            line-height: 1.35;
            color: #000;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
        }

        .center {
            text-align: center;
        }

        .bold {
            font-weight: 700;
        }

        .shop-name {
            font-size: {{ $paperWidth === 58 ? '13px' : '15px' }};
            font-weight: 700;
            letter-spacing: 0.3px;
            line-height: 1.25;
        }

        .stall-name {
            font-size: {{ $paperWidth === 58 ? '11px' : '12px' }};
            font-weight: 700;
            margin-top: 2px;
        }

        .stall-sub {
            font-size: {{ $paperWidth === 58 ? '10px' : '11px' }};
            margin-top: 1px;
        }

        .divider {
            border-top: 1px dashed #000;
            margin: 6px 0;
        }

        .token-label {
            font-size: {{ $paperWidth === 58 ? '10px' : '11px' }};
            font-weight: 700;
            letter-spacing: 1.4px;
            margin-top: 2px;
        }

        .token-box {
            border: 2px solid #000;
            padding: {{ $paperWidth === 58 ? '5px 4px' : '7px 6px' }};
            margin: 5px 0;
            text-align: center;
            font-size: {{ $paperWidth === 58 ? '24px' : '30px' }};
            font-weight: 700;
            line-height: 1.1;
            letter-spacing: 1px;
            word-break: break-word;
        }

        .reprint-tag {
            display: inline-block;
            border: 1px solid #000;
            padding: 1px 6px;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.8px;
            margin-bottom: 4px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .meta-table td {
            padding: 1.5px 0;
            vertical-align: top;
            font-size: {{ $paperWidth === 58 ? '10.5px' : '11.5px' }};
        }

        .meta-label {
            width: {{ $paperWidth === 58 ? '16mm' : '20mm' }};
            font-weight: 700;
            white-space: nowrap;
        }

        .meta-sep {
            width: 3mm;
            text-align: center;
            font-weight: 700;
        }

        .meta-val {
            word-break: break-word;
        }

        .items-table th {
            padding: 3px 0;
            font-size: {{ $paperWidth === 58 ? '10px' : '11px' }};
            font-weight: 700;
            border-top: 1px dashed #000;
            border-bottom: 1px dashed #000;
            text-align: left;
        }

        .items-table th.qty-col {
            text-align: right;
            width: {{ $paperWidth === 58 ? '11mm' : '13mm' }};
        }

        .items-table td {
            padding: 3px 0;
            vertical-align: top;
            font-size: {{ $paperWidth === 58 ? '11px' : '12px' }};
        }

        .items-table td.item-name {
            padding-right: 4px;
            word-break: break-word;
        }

        .items-table td.qty-col {
            text-align: right;
            font-weight: 700;
            white-space: nowrap;
        }

        .summary-table td {
            padding: 2px 0;
            font-size: {{ $paperWidth === 58 ? '11px' : '12px' }};
        }

        .summary-table td.right {
            text-align: right;
            font-weight: 700;
            white-space: nowrap;
        }

        .notes-box {
            margin-top: 4px;
            padding: 3px 4px;
            border: 1px dashed #000;
            font-size: {{ $paperWidth === 58 ? '10px' : '11px' }};
            word-break: break-word;
        }

        .footer-msg {
            text-align: center;
            font-size: {{ $paperWidth === 58 ? '10px' : '11px' }};
            font-weight: 700;
            margin-top: 4px;
        }

        .footer-thanks {
            text-align: center;
            font-size: {{ $paperWidth === 58 ? '10px' : '11px' }};
            margin-top: 3px;
            padding-bottom: 2mm;
        }

        @media print {
            html, body {
                width: {{ $paperWidth }}mm;
                background: #fff !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .no-print {
                display: none !important;
            }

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
        <button type="button" class="no-print-btn" onclick="window.print()">Print Token ({{ $paperWidth }}mm)</button>
        <div class="no-print-meta">
            Target: {{ $printerConfig['printer_name'] ?? 'Default Printer' }} &bull; {{ $paperWidth }}mm Thermal Roll
        </div>
    </div>

    <div class="ticket" id="tokenTicketRoot">
        <div class="center shop-name">{{ strtoupper($shopName) }}</div>
        @if ($token->event)
            <div class="center stall-name">{{ strtoupper($token->event->name) }}</div>
            <div class="center stall-sub">{{ strtoupper($token->event->place) }} ({{ $token->event->code }})</div>
        @endif

        <div class="divider"></div>
        <div class="center token-label">ORDER TOKEN</div>
        <div class="token-box">{{ $token->token_number }}</div>
        @if ($isReprint)
            <div class="center"><span class="reprint-tag">*** REPRINT ***</span></div>
        @endif

        <table class="meta-table">
            <tr>
                <td class="meta-label">Order No</td>
                <td class="meta-sep">:</td>
                <td class="meta-val bold">{{ $order->order_number }}</td>
            </tr>
            <tr>
                <td class="meta-label">Issued</td>
                <td class="meta-sep">:</td>
                <td class="meta-val">{{ $token->issued_at->format('d M Y, h:i A') }}</td>
            </tr>
            <tr>
                <td class="meta-label">Customer</td>
                <td class="meta-sep">:</td>
                <td class="meta-val">{{ $order->customer_name }}</td>
            </tr>
            <tr>
                <td class="meta-label">Payment</td>
                <td class="meta-sep">:</td>
                <td class="meta-val bold">{{ strtoupper($order->payment_status === 'success' ? 'PAID' : $order->payment_status) }}</td>
            </tr>
        </table>

        <div style="margin-top: 5px;">
            <table class="items-table">
                <thead>
                    <tr>
                        <th>ITEM</th>
                        <th class="qty-col">QTY</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr>
                            <td class="item-name">{{ $item->product_name }}</td>
                            <td class="qty-col">x{{ $item->quantity }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="divider"></div>

        <table class="summary-table">
            <tr>
                <td>Total Items</td>
                <td class="right">{{ $order->total_products }}</td>
            </tr>
            <tr>
                <td class="bold">Total Paid</td>
                <td class="right">{{ $currency }}{{ number_format((float) $order->total_amount, 2) }}</td>
            </tr>
        </table>

        @if (! empty($order->notes))
            <div class="notes-box">
                <span class="bold">Note:</span> {{ $order->notes }}
            </div>
        @endif

        <div class="divider"></div>
        <div class="footer-msg">Please collect your order at counter.</div>
        <div class="footer-thanks">Thank you for your order!</div>
    </div>

    @if (request()->boolean('autoprint'))
        <script>
            if (window.self === window.top) {
                window.addEventListener('load', function () {
                    setTimeout(function () {
                        window.print();
                    }, 120);
                });
            }
        </script>
    @endif
</body>
</html>
