@php
    $paperWidth = (int) ($printerConfig['paper_width'] ?? 80) <= 58 ? 58 : 80;
    $contentWidthMm = $paperWidth === 58 ? 48 : 72;
    $rawCurrency = (string) ($currencySymbol ?? '₹');
    $displayCurrency = $rawCurrency === '₹' ? 'INR ' : $rawCurrency;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Token Ticket - {{ $token->token_number }}</title>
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
            padding: {{ $paperWidth === 58 ? '2.5mm 2.5mm 9mm' : '3mm 3mm 11mm' }};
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

        .shop-logo-wrap {
            text-align: center;
            margin: 0 0 4px;
        }

        .shop-logo {
            display: block;
            width: {{ $paperWidth === 58 ? '22mm' : '28mm' }};
            max-width: 100%;
            height: auto;
            margin: 0 auto;
            object-fit: contain;
        }

        .divider {
            border-top: 1px dashed #000;
            margin: 6px 0;
        }

        .token-label {
            font-size: {{ $paperWidth === 58 ? '11px' : '12px' }};
            font-weight: 400;
            letter-spacing: 0.4px;
            margin-top: 1px;
        }

        .token-box {
            padding: 2px 0;
            margin: 0;
            text-align: center;
            font-size: {{ $paperWidth === 58 ? '24px' : '28px' }};
            font-weight: 700;
            line-height: 1.1;
            letter-spacing: 0.5px;
            word-break: break-word;
        }

        .token-datetime-wrap {
            text-align: center;
            margin: 8px 0 4px;
        }

        .token-datetime {
            display: inline-block;
            color: #000;
            font-size: {{ $paperWidth === 58 ? '13px' : '16px' }};
            font-weight: 700;
            line-height: 1.25;
            letter-spacing: {{ $paperWidth === 58 ? '0' : '0.2px' }};
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .meta-table td {
            padding: 1px 0;
            vertical-align: top;
            font-size: {{ $paperWidth === 58 ? '10.5px' : '11.5px' }};
            font-weight: 400;
        }

        .meta-label {
            width: {{ $paperWidth === 58 ? '16mm' : '19mm' }};
            white-space: nowrap;
        }

        .meta-sep {
            width: 3mm;
            text-align: center;
        }

        .meta-val {
            word-break: break-word;
        }

        .items-table th {
            padding: 4px 0;
            font-size: {{ $paperWidth === 58 ? '11px' : '12px' }};
            font-weight: 700;
            border-top: 1px dashed #000;
            border-bottom: 1px dashed #000;
            text-align: left;
        }

        .items-table th.qty-col {
            text-align: right;
            width: {{ $paperWidth === 58 ? '9mm' : '11mm' }};
            padding-right: 6px;
        }

        .items-table th.price-col {
            text-align: right;
            width: {{ $paperWidth === 58 ? '14mm' : '17mm' }};
        }

        .items-table td {
            padding: 2.5px 0;
            vertical-align: top;
            font-size: {{ $paperWidth === 58 ? '11px' : '12px' }};
        }

        .items-table td.item-name {
            padding-right: 4px;
            word-break: break-word;
        }

        .items-table td.qty-col {
            text-align: right;
            font-weight: 400;
            white-space: nowrap;
            padding-right: 6px;
        }

        .items-table td.price-col {
            text-align: right;
            font-weight: 400;
            white-space: nowrap;
        }

        .summary-table td {
            padding: 1.5px 0;
            font-size: {{ $paperWidth === 58 ? '11px' : '12px' }};
        }

        .summary-table td.right {
            text-align: right;
            white-space: nowrap;
        }

        .footer-msg {
            text-align: center;
            font-size: {{ $paperWidth === 58 ? '10.5px' : '11.5px' }};
            font-weight: 400;
            margin-top: 4px;
        }

        .footer-thanks {
            text-align: center;
            font-size: {{ $paperWidth === 58 ? '10.5px' : '11.5px' }};
            font-weight: 700;
            margin-top: 2px;
            padding-bottom: 1mm;
        }

        .footer-branding-wrap {
            text-align: center;
            margin: 6px 0 0;
        }

        .footer-branding-img {
            display: block;
            width: {{ $paperWidth === 58 ? '24mm' : '30mm' }};
            max-width: 100%;
            height: auto;
            margin: 0 auto;
            object-fit: contain;
        }

        .footer-quote {
            text-align: center;
            font-size: {{ $paperWidth === 58 ? '10.5px' : '11.5px' }};
            font-weight: 400;
            line-height: 1.35;
            margin-top: 5px;
        }

        @media print {
            html, body {
                width: 100%;
                background: #fff !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .no-print {
                display: none !important;
            }

            .ticket {
                width: 100%;
                max-width: {{ $contentWidthMm }}mm;
                margin: 0 auto !important;
                padding: {{ $paperWidth === 58 ? '2.5mm 2.5mm 9mm' : '3mm 3mm 11mm' }};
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
            Target: {{ $printerConfig['printer_name'] ?: 'Default Printer' }} &bull; {{ $paperWidth }}mm Thermal Roll
        </div>
    </div>

    <div class="ticket" id="tokenTicketRoot">
        @if (! empty($tokenLogoSrc))
            <div class="center shop-logo-wrap">
                <img src="{{ $tokenLogoSrc }}" alt="{{ $shopName }} Logo" class="shop-logo">
            </div>
        @endif

        <div class="divider"></div>
        <div class="center token-label">ORDER TOKEN</div>
        <div class="token-box">{{ $token->token_number }}</div>
        <div class="token-datetime-wrap">
            <span class="token-datetime">{{ $token->issued_at->format('d M Y, h:i A') }}</span>
        </div>
        <div class="divider"></div>

        <table class="meta-table">
            @if ($token->event)
                <tr>
                    <td class="meta-label">Event</td>
                    <td class="meta-sep">:</td>
                    <td class="meta-val">{{ $token->event->name }}</td>
                </tr>
                <tr>
                    <td class="meta-label">City</td>
                    <td class="meta-sep">:</td>
                    <td class="meta-val">{{ $token->event->place }}</td>
                </tr>
            @endif
            <tr>
                <td class="meta-label">Order No</td>
                <td class="meta-sep">:</td>
                <td class="meta-val">{{ $order->order_number }}</td>
            </tr>
            <tr>
                <td class="meta-label">Customer</td>
                <td class="meta-sep">:</td>
                <td class="meta-val">{{ $order->customer_name }}</td>
            </tr>
            <tr>
                <td class="meta-label">Payment</td>
                <td class="meta-sep">:</td>
                <td class="meta-val">{{ strtoupper($order->payment_status === 'success' ? 'PAID' : $order->payment_status) }}</td>
            </tr>
        </table>

        <div style="margin-top: 6px;">
            <table class="items-table">
                <thead>
                    <tr>
                        <th>ITEM</th>
                        <th class="qty-col">QTY</th>
                        <th class="price-col">PRICE</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr>
                            <td class="item-name">{{ $item->product_name }}</td>
                            <td class="qty-col">x{{ $item->quantity }}</td>
                            <td class="price-col">{{ number_format($item->amountWithoutGst(), 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="divider"></div>

        <table class="summary-table">
            <tr>
                <td>Total Items:</td>
                <td class="right">{{ $order->total_products }}</td>
            </tr>
            <tr>
                <td>Subtotal:</td>
                <td class="right">{{ number_format($order->netSubtotal(), 2) }}</td>
            </tr>
            <tr>
                <td>GST: 40%</td>
                <td class="right">{{ number_format((float) $order->gst_amount, 2) }}</td>
            </tr>
            <tr>
                <td class="bold">Total Paid:</td>
                <td class="right bold">{{ $displayCurrency }}{{ number_format((float) $order->total_amount, 2) }}</td>
            </tr>
        </table>

        @if (! empty($order->notes))
            <div class="divider"></div>
            <table class="meta-table">
                <tr>
                    <td class="meta-label">Note</td>
                    <td class="meta-sep">:</td>
                    <td class="meta-val">{{ $order->notes }}</td>
                </tr>
            </table>
        @endif

        <div class="divider"></div>
        <div class="footer-msg">Please collect your order at the counter as per your token number.</div>
        <div class="footer-thanks">Thank you for your order!</div>
        @if (! empty($personalBrandingSrc))
            <div class="center footer-branding-wrap">
                <img src="{{ $personalBrandingSrc }}" alt="Branding" class="footer-branding-img">
            </div>
        @endif
        <div class="footer-quote">
            <div>A Visionary Mind.</div>
            <div>An Innovative Approach.</div>
            <div>A Lasting Impact.</div>
        </div>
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
