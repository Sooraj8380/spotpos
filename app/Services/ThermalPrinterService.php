<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Order;
use App\Models\PrinterJob;
use App\Models\Token;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ThermalPrinterService
{
    public function __construct(private readonly SettingService $settings)
    {
    }

    public function printTokenReceipt(
        Order $order,
        Token $token,
        bool $isReprint = false,
        ?int $printedByUserId = null
    ): PrinterJob {
        $order->loadMissing(['items', 'event']);
        $payload = $this->buildEscPosTokenReceipt($order, $token, $isReprint);
        $jobType = $isReprint ? PrinterJob::TYPE_REPRINT_TOKEN : PrinterJob::TYPE_TOKEN_RECEIPT;

        return $this->dispatchPrintJob($order, $token, $jobType, $payload, $printedByUserId);
    }

    public function printOrderReceipt(
        Order $order,
        bool $isReprint = false,
        ?int $printedByUserId = null
    ): PrinterJob {
        $order->loadMissing(['items', 'token', 'latestPayment', 'event']);
        $payload = $this->buildEscPosOrderReceipt($order, $isReprint);
        $jobType = $isReprint ? PrinterJob::TYPE_REPRINT_ORDER : PrinterJob::TYPE_ORDER_RECEIPT;

        return $this->dispatchPrintJob($order, $order->token, $jobType, $payload, $printedByUserId);
    }

    public function shouldAutoPrint(Order $order): bool
    {
        $config = $this->resolvePrinterConfig($order);

        return (bool) $config['auto_print'];
    }

    /**
     * Resolve effective printer settings for an order:
     * Event-level settings take precedence unless set to inherit global settings.
     *
     * @return array{driver: string, printer_name: string, connection: string, ip: string, port: int, paper_width: int, auto_print: bool}
     */
    public function resolvePrinterConfig(Order $order): array
    {
        $order->loadMissing('event');
        $event = $order->event;

        if ($event && $event->printer_mode && $event->printer_mode !== Event::PRINTER_MODE_INHERIT_GLOBAL) {
            $mode = $event->printer_mode;
            $driver = match ($mode) {
                Event::PRINTER_MODE_NETWORK => 'network',
                Event::PRINTER_MODE_STALL_BROWSER => 'stall_browser',
                default => 'log',
            };
            $connection = match ($mode) {
                Event::PRINTER_MODE_NETWORK => 'network',
                Event::PRINTER_MODE_STALL_BROWSER => 'browser',
                default => 'log',
            };

            return [
                'driver' => $driver,
                'printer_name' => (string) ($event->printer_name ?: ($event->name . ' Counter')),
                'connection' => $connection,
                'ip' => trim((string) ($event->printer_ip ?? '')),
                'port' => (int) ($event->printer_port ?: 9100),
                'paper_width' => (int) ($event->printer_paper_width ?: 80),
                'auto_print' => (bool) $event->printer_auto_print,
            ];
        }

        return [
            'driver' => (string) $this->settings->get('printer_driver', 'log'),
            'printer_name' => (string) $this->settings->get('printer_name', 'POS-80 Thermal'),
            'connection' => (string) $this->settings->get('printer_connection', 'network'),
            'ip' => trim((string) $this->settings->get('printer_ip', '192.168.1.100')),
            'port' => (int) $this->settings->get('printer_port', 9100),
            'paper_width' => (int) $this->settings->get('printer_paper_width', 80),
            'auto_print' => filter_var($this->settings->get('printer_auto_print', false), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * Dispatch print job safely. A failed or queued print job never rolls back
     * or duplicates orders or tokens, and event_id keeps queues strictly isolated.
     */
    private function dispatchPrintJob(
        Order $order,
        ?Token $token,
        string $jobType,
        string $payload,
        ?int $printedByUserId = null
    ): PrinterJob {
        $config = $this->resolvePrinterConfig($order);
        $driver = $config['driver'];
        $dispatchMode = $driver === 'stall_browser'
            ? PrinterJob::DISPATCH_SPOT_PULL
            : PrinterJob::DISPATCH_SERVER;

        $job = PrinterJob::create([
            'order_id' => $order->id,
            'token_id' => $token?->id,
            'event_id' => $order->event_id,
            'job_type' => $jobType,
            'printer_name' => $config['printer_name'],
            'printer_connection' => $config['connection'],
            'dispatch_mode' => $dispatchMode,
            'status' => $dispatchMode === PrinterJob::DISPATCH_SPOT_PULL
                ? PrinterJob::STATUS_PENDING
                : PrinterJob::STATUS_PRINTING,
            'payload' => $payload,
            'attempts' => 1,
            'printed_by' => $printedByUserId,
        ]);

        if ($dispatchMode === PrinterJob::DISPATCH_SPOT_PULL) {
            return $job;
        }

        try {
            if ($driver === 'network') {
                $this->sendToNetworkPrinter($payload, $config['ip'], $config['port']);
            } else {
                Log::info('Thermal printer job (log driver)', [
                    'printer_job_id' => $job->id,
                    'event_id' => $order->event_id,
                    'order_number' => $order->order_number,
                    'token_number' => $token?->token_number,
                    'job_type' => $jobType,
                ]);
            }

            $job->update([
                'status' => PrinterJob::STATUS_SUCCESS,
                'printed_at' => now(),
                'error_message' => null,
            ]);

            if ($token && in_array($jobType, [PrinterJob::TYPE_TOKEN_RECEIPT, PrinterJob::TYPE_REPRINT_TOKEN], true)) {
                $token->increment('printed_count');
                $token->update(['last_printed_at' => now()]);
            }
        } catch (Throwable $e) {
            $job->update([
                'status' => PrinterJob::STATUS_FAILED,
                'error_message' => $e->getMessage(),
            ]);

            Log::warning('Thermal print job failed without affecting order/token', [
                'printer_job_id' => $job->id,
                'event_id' => $order->event_id,
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $job;
    }

    private function sendToNetworkPrinter(string $escPosPayload, string $ip, int $port): void
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            throw new RuntimeException('Invalid thermal printer IP address configured.');
        }

        if ($port < 1 || $port > 65535) {
            throw new RuntimeException('Invalid thermal printer port configured.');
        }

        $socket = @fsockopen($ip, $port, $errno, $errstr, 3);
        if (! $socket) {
            throw new RuntimeException("Unable to connect to thermal printer at {$ip}:{$port} ({$errstr})");
        }

        try {
            fwrite($socket, $escPosPayload);
            fflush($socket);
        } finally {
            fclose($socket);
        }
    }

    public function buildEscPosTokenReceipt(Order $order, Token $token, bool $isReprint = false): string
    {
        $config = $this->resolvePrinterConfig($order);
        $shopName = $this->sanitizeEscPosText((string) $this->settings->get('shop_name', 'SpotPOS Cafe & Bistro'));
        $width = $config['paper_width'] >= 80 ? 42 : 32;
        $divider = str_repeat('-', $width);

        $esc = "\x1B";
        $gs = "\x1D";

        $lines = [];
        $lines[] = $esc . '@'; // Initialize printer
        $lines[] = $esc . 'a' . "\x01"; // Center align
        $lines[] = $esc . 'E' . "\x01" . strtoupper($shopName) . $esc . 'E' . "\x00";
        if ($order->event) {
            $lines[] = $esc . 'E' . "\x01" . strtoupper($this->sanitizeEscPosText($order->event->place)) . ' (' . $this->sanitizeEscPosText($order->event->code) . ')' . $esc . 'E' . "\x00";
        }
        if ($isReprint) {
            $lines[] = '*** REPRINT ***';
        }
        $lines[] = $divider;
        $lines[] = 'ORDER TOKEN';
        $lines[] = $gs . '!' . "\x11" . $this->sanitizeEscPosText($token->token_number) . $gs . '!' . "\x00"; // Double height & width
        $lines[] = $divider;
        $lines[] = $esc . 'a' . "\x00"; // Left align
        if ($order->event) {
            $lines[] = 'Event    : ' . $this->sanitizeEscPosText($order->event->name);
            $lines[] = 'City     : ' . $this->sanitizeEscPosText($order->event->place);
        }
        $lines[] = 'Order No : ' . $this->sanitizeEscPosText($order->order_number);
        $lines[] = 'Customer : ' . $this->sanitizeEscPosText($order->customer_name);
        $lines[] = 'Date     : ' . $token->issued_at->format('d M Y, h:i A');
        $lines[] = $divider;

        foreach ($order->items as $item) {
            $lines[] = sprintf('%-28s x%d', mb_substr($this->sanitizeEscPosText($item->product_name), 0, 28), $item->quantity);
        }

        $lines[] = $divider;
        $lines[] = 'Total Items: ' . $order->total_products;
        $lines[] = 'Total Paid : INR ' . number_format((float) $order->total_amount, 2);
        $lines[] = "\n" . $esc . 'a' . "\x01" . 'Please collect your order at counter' . "\n\n\n";
        $lines[] = $gs . 'V' . "\x01"; // Partial cut

        return implode("\n", $lines);
    }

    public function buildEscPosOrderReceipt(Order $order, bool $isReprint = false): string
    {
        $config = $this->resolvePrinterConfig($order);
        $shopName = $this->sanitizeEscPosText((string) $this->settings->get('shop_name', 'SpotPOS Cafe & Bistro'));
        $shopAddress = $this->sanitizeEscPosText((string) $this->settings->get('shop_address', ''));
        $shopPhone = $this->sanitizeEscPosText((string) $this->settings->get('shop_contact_number', ''));
        $gstin = $this->sanitizeEscPosText((string) $this->settings->get('gstin', ''));
        $width = $config['paper_width'] >= 80 ? 42 : 32;
        $divider = str_repeat('-', $width);

        $esc = "\x1B";
        $gs = "\x1D";

        $lines = [];
        $lines[] = $esc . '@';
        $lines[] = $esc . 'a' . "\x01";
        $lines[] = $esc . 'E' . "\x01" . strtoupper($shopName) . $esc . 'E' . "\x00";
        if ($order->event) {
            $lines[] = $this->sanitizeEscPosText($order->event->name) . ' - ' . $this->sanitizeEscPosText($order->event->place);
        }
        if ($shopAddress !== '') {
            $lines[] = $shopAddress;
        }
        if ($shopPhone !== '') {
            $lines[] = 'Tel: ' . $shopPhone;
        }
        if ($gstin !== '') {
            $lines[] = 'GSTIN: ' . $gstin;
        }
        if ($isReprint) {
            $lines[] = '*** DUPLICATE RECEIPT ***';
        }
        $lines[] = $divider;
        $lines[] = $esc . 'a' . "\x00";
        if ($order->event) {
            $lines[] = 'Event   : ' . $this->sanitizeEscPosText($order->event->name) . ' (' . $this->sanitizeEscPosText($order->event->code) . ')';
        }
        $lines[] = 'Order   : ' . $this->sanitizeEscPosText($order->order_number);
        $lines[] = 'Token   : ' . $this->sanitizeEscPosText((string) ($order->token_number ?? 'Pending'));
        $lines[] = 'Customer: ' . $this->sanitizeEscPosText($order->customer_name) . ' (' . $this->sanitizeEscPosText($order->customer_mobile) . ')';
        $lines[] = 'Date    : ' . $order->ordered_at->format('d M Y, h:i A');
        $lines[] = $divider;

        foreach ($order->items as $item) {
            $lines[] = sprintf(
                '%-20s %2dx %-7s %8s',
                mb_substr($this->sanitizeEscPosText($item->product_name), 0, 20),
                $item->quantity,
                number_format((float) $item->unit_price, 2),
                number_format((float) $item->line_total, 2)
            );
        }

        $lines[] = $divider;
        $lines[] = sprintf('%-28s %12s', 'Subtotal:', number_format((float) $order->subtotal, 2));
        $lines[] = sprintf('%-28s %12s', 'Discount:', '-' . number_format((float) $order->discount_amount, 2));
        $lines[] = sprintf('%-28s %12s', 'GST:', number_format((float) $order->gst_amount, 2));
        $lines[] = $esc . 'E' . "\x01" . sprintf('%-28s %12s', 'TOTAL (INR):', number_format((float) $order->total_amount, 2)) . $esc . 'E' . "\x00";
        $lines[] = $divider;
        $lines[] = 'Payment Status: ' . strtoupper($this->sanitizeEscPosText($order->payment_status));
        $lines[] = "\n" . $esc . 'a' . "\x01" . 'Thank you for your order!' . "\n\n\n";
        $lines[] = $gs . 'V' . "\x01";

        return implode("\n", $lines);
    }

    /**
     * Strip ASCII control characters (including ESC 0x1B and GS 0x1D) to prevent
     * ESC/POS thermal printer command injection from untrusted order inputs.
     */
    private function sanitizeEscPosText(string $value): string
    {
        $stripped = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/', ' ', $stripped) ?? '');
    }
}
