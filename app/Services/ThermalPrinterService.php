<?php

namespace App\Services;

use App\Http\Controllers\Api\V1\StallPrintAgentController;
use App\Models\Event;
use App\Models\Order;
use App\Models\PrinterJob;
use App\Models\Token;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Process;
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

    public function isDirectWindowsSpoolerSupported(): bool
    {
        if (is_callable(config('services.thermal_printer.windows_fake'))) {
            return true;
        }

        $override = config('services.thermal_printer.direct_windows_supported');
        if ($override !== null) {
            return (bool) $override;
        }

        return PHP_OS_FAMILY === 'Windows';
    }

    public function isUsbAgentOnline(?int $eventId): bool
    {
        if (! $eventId) {
            return false;
        }

        $heartbeat = Cache::get(StallPrintAgentController::heartbeatCacheKey($eventId));
        $seenAt = is_array($heartbeat) && ! empty($heartbeat['seen_at'])
            ? Carbon::parse($heartbeat['seen_at'])
            : null;

        return $seenAt !== null && $seenAt->greaterThanOrEqualTo(now()->subSeconds(20));
    }

    public function isSpotPullDriver(string $driver): bool
    {
        if ($driver === 'stall_browser') {
            return true;
        }

        // Direct Windows USB spooler printing cannot execute on a non-Windows (Linux) host;
        // route jobs through the Stall Pull Queue so either Chrome Auto-Print or a USB agent prints them.
        return $driver === 'windows_usb' && ! $this->isDirectWindowsSpoolerSupported();
    }

    public function isBrowserAutoPrintDriver(string $driver): bool
    {
        return $driver === 'stall_browser';
    }

    /**
     * Determine whether the open stall browser tab should trigger window.print().
     *
     * Only enabled when explicitly set to 'stall_browser'. 'auto' and 'windows_usb'
     * print silently via direct winspool.drv (local) or the Silent Windows Print Connector (Live)
     * without ever opening a browser print popup dialog.
     *
     * @param  array<string, mixed>|null  $config
     */
    public function shouldUseBrowserAutoPrint(?Event $event, ?array $config = null): bool
    {
        $resolved = $config ?? $this->resolvePrinterConfigForEvent($event);
        if (empty($resolved['auto_print'])) {
            return false;
        }

        return $resolved['driver'] === 'stall_browser';
    }

    /**
     * Resolve effective printer settings for an order:
     * Event-level settings take precedence unless set to inherit global settings.
     *
     * @return array{driver: string, configured_driver: string, printer_name: string, connection: string, ip: string, port: int, paper_width: int, auto_print: bool}
     */
    public function resolvePrinterConfig(Order $order): array
    {
        $order->loadMissing('event');

        return $this->resolvePrinterConfigForEvent($order->event);
    }

    /**
     * Resolve effective printer settings for an event (or global defaults when null/inherited).
     *
     * @return array{driver: string, configured_driver: string, printer_name: string, connection: string, ip: string, port: int, paper_width: int, auto_print: bool}
     */
    public function resolvePrinterConfigForEvent(?Event $event): array
    {
        if ($event && $event->printer_mode && $event->printer_mode !== Event::PRINTER_MODE_INHERIT_GLOBAL) {
            $mode = $event->printer_mode;
            $driver = match ($mode) {
                Event::PRINTER_MODE_AUTO => $this->resolveAutoDriverForEvent($event),
                Event::PRINTER_MODE_WINDOWS_USB => 'windows_usb',
                Event::PRINTER_MODE_NETWORK => 'network',
                Event::PRINTER_MODE_STALL_BROWSER => 'stall_browser',
                default => 'log',
            };
            $connection = match ($driver) {
                'windows_usb' => 'usb',
                'network' => 'network',
                'stall_browser' => 'browser',
                default => 'log',
            };

            $configuredName = trim((string) ($event->printer_name ?? ''));
            $resolvedName = $driver === 'windows_usb'
                ? $configuredName
                : ($configuredName !== '' ? $configuredName : ($event->name . ' Counter'));

            return [
                'driver' => $driver,
                'configured_driver' => $mode,
                'printer_name' => $resolvedName,
                'connection' => $connection,
                'ip' => trim((string) ($event->printer_ip ?? '')),
                'port' => (int) ($event->printer_port ?: 9100),
                'paper_width' => (int) ($event->printer_paper_width ?: 80),
                'auto_print' => (bool) $event->printer_auto_print,
            ];
        }

        $configuredGlobalDriver = (string) $this->settings->get('printer_driver', 'log');
        $globalDriver = $configuredGlobalDriver === Event::PRINTER_MODE_AUTO
            ? $this->resolveAutoDriverForEvent($event)
            : $configuredGlobalDriver;
        $globalName = trim((string) $this->settings->get('printer_name', $globalDriver === 'windows_usb' ? '' : 'POS-80 Thermal'));
        $defaultConnection = match ($globalDriver) {
            'windows_usb' => 'usb',
            'stall_browser' => 'browser',
            'network' => 'network',
            default => 'log',
        };
        $storedConnection = (string) $this->settings->get('printer_connection', $defaultConnection);

        return [
            'driver' => $globalDriver,
            'configured_driver' => $configuredGlobalDriver,
            'printer_name' => $globalName,
            'connection' => $configuredGlobalDriver === Event::PRINTER_MODE_AUTO || $storedConnection === 'auto'
                ? $defaultConnection
                : $storedConnection,
            'ip' => trim((string) $this->settings->get('printer_ip', '192.168.1.100')),
            'port' => (int) $this->settings->get('printer_port', 9100),
            'paper_width' => (int) $this->settings->get('printer_paper_width', 80),
            'auto_print' => filter_var($this->settings->get('printer_auto_print', false), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    private function resolveAutoDriverForEvent(?Event $event): string
    {
        // Always route 'auto' through Windows USB ESC/POS (direct winspool.drv on local Windows,
        // or Silent Windows Print Connector queue on remote Linux) so no browser print dialog pops up.
        return 'windows_usb';
    }

    public static function testPrintCacheKey(int $eventId): string
    {
        return "stall_print_test_job.{$eventId}";
    }

    /**
     * Dispatch a lightweight ESC/POS test ticket without creating a dummy order or token.
     *
     * @return array{status: string, message: string, printer_name: string}
     */
    public function dispatchTestPrint(Event $event): array
    {
        $config = $this->resolvePrinterConfigForEvent($event);
        $driver = $config['driver'];
        $printerName = $config['printer_name'] !== '' ? $config['printer_name'] : 'POS-80C';
        $payload = $this->buildEscPosTestTicket($event, $config);

        if ($driver === 'log') {
            Log::info('Thermal printer test ticket (log driver)', [
                'event_id' => $event->id,
                'event_code' => $event->code,
                'printer_name' => $printerName,
            ]);

            return [
                'status' => 'logged',
                'printer_name' => $printerName,
                'message' => 'Test print logged to laravel.log (Printer mode is currently Log Only).',
            ];
        }

        if ($driver === 'network') {
            $this->sendToNetworkPrinter($payload, $config['ip'], $config['port']);

            return [
                'status' => 'printed',
                'printer_name' => $config['ip'] . ':' . $config['port'],
                'message' => "Test ticket sent directly to network printer {$config['ip']}:{$config['port']}.",
            ];
        }

        if ($driver === 'windows_usb' && $this->isDirectWindowsSpoolerSupported()) {
            $resolvedPrinter = $this->sendToWindowsPrinter($payload, $config['printer_name'], 'SpotPOS-TEST');

            return [
                'status' => 'printed',
                'printer_name' => $resolvedPrinter ?: $printerName,
                'message' => 'Test ticket printed directly to ' . ($resolvedPrinter ?: $printerName) . '.',
            ];
        }

        if ($this->isSpotPullDriver($driver)) {
            Cache::put(self::testPrintCacheKey($event->id), [
                'id' => 0,
                'is_test' => true,
                'event_code' => $event->code,
                'token_number' => 'TEST-PRINT',
                'order_number' => 'TEST-' . $event->code,
                'printer_name' => $printerName,
                'paper_width' => (int) ($config['paper_width'] ?: 80),
                'payload_base64' => base64_encode($payload),
            ], now()->addMinutes(5));

            $agentOnline = $this->isUsbAgentOnline($event->id);

            return [
                'status' => 'queued',
                'printer_name' => $printerName,
                'message' => $agentOnline
                    ? "Test ticket sent to Silent Print Connector for {$printerName} (prints in ~1s)."
                    : "Test ticket queued for {$printerName}. Run Install-and-Start-Printer.bat on the stall PC to print it automatically.",
            ];
        }

        return [
            'status' => 'queued',
            'printer_name' => $printerName,
            'message' => "Test ticket prepared for {$printerName}.",
        ];
    }

    /**
     * @param  array<string, mixed>|null  $config
     */
    public function buildEscPosTestTicket(Event $event, ?array $config = null): string
    {
        $resolved = $config ?? $this->resolvePrinterConfigForEvent($event);
        $shopName = $this->sanitizeEscPosText((string) $this->settings->get('shop_name', 'SpotPOS Cafe & Bistro'));
        $width = ((int) ($resolved['paper_width'] ?? 80)) >= 80 ? 48 : 32;
        $divider = str_repeat('-', $width);
        $printerLabel = ($resolved['printer_name'] ?? '') !== '' ? (string) $resolved['printer_name'] : 'POS-80C';

        $esc = "\x1B";
        $gs = "\x1D";

        $lines = [
            $esc . '@' . $esc . 'a' . "\x01",
            $esc . 'E' . "\x01" . strtoupper($shopName) . $esc . 'E' . "\x00",
            $esc . 'E' . "\x01" . strtoupper($this->sanitizeEscPosText($event->name)) . $esc . 'E' . "\x00",
            strtoupper($this->sanitizeEscPosText($event->place)) . ' (' . $this->sanitizeEscPosText($event->code) . ')',
            $divider,
            $gs . '!' . "\x11" . $esc . 'E' . "\x01" . 'TEST PRINT OK' . $esc . 'E' . "\x00" . $gs . '!' . "\x00",
            $divider,
            $esc . 'a' . "\x00",
        ];

        foreach ($this->formatEscPosMetaRow('Printer', $printerLabel, $width) as $line) {
            $lines[] = $line;
        }
        foreach ($this->formatEscPosMetaRow('Width', ((int) ($resolved['paper_width'] ?? 80)) . 'mm Thermal', $width) as $line) {
            $lines[] = $line;
        }
        foreach ($this->formatEscPosMetaRow('Mode', 'Silent Auto-Print (No Popup)', $width) as $line) {
            $lines[] = $line;
        }
        foreach ($this->formatEscPosMetaRow('Time', now()->format('d M Y, h:i:s A'), $width) as $line) {
            $lines[] = $line;
        }

        $lines[] = $divider;
        $lines[] = $esc . 'a' . "\x01" . 'Zero-popup direct print verified!';
        $lines[] = "\n\n\n\n\n";
        $lines[] = $gs . 'V' . "\x01";

        return implode("\n", $lines);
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
        $dispatchMode = $this->isSpotPullDriver($driver)
            ? PrinterJob::DISPATCH_SPOT_PULL
            : PrinterJob::DISPATCH_SERVER;

        $job = PrinterJob::create([
            'order_id' => $order->id,
            'token_id' => $token?->id,
            'event_id' => $order->event_id,
            'job_type' => $jobType,
            'printer_name' => $config['printer_name'] !== '' ? $config['printer_name'] : ($driver === 'windows_usb' ? 'Windows Default Printer' : 'POS-80 Thermal'),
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
            $resolvedPrinterName = null;
            if ($driver === 'windows_usb') {
                $docTitle = 'SpotPOS-' . ($token?->token_number ?? $order->order_number);
                $resolvedPrinterName = $this->sendToWindowsPrinter($payload, $config['printer_name'], $docTitle);
            } elseif ($driver === 'network') {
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
                'printer_name' => ($resolvedPrinterName !== null && $resolvedPrinterName !== '') ? $resolvedPrinterName : $job->printer_name,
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

    /**
     * Send raw ESC/POS bytes directly to a Windows local/USB or shared printer via winspool.drv.
     */
    protected function sendToWindowsPrinter(string $escPosPayload, string $printerName, string $docName = 'SpotPOS Receipt'): string
    {
        $fakeCallback = config('services.thermal_printer.windows_fake');
        if (is_callable($fakeCallback)) {
            return (string) $fakeCallback($escPosPayload, $printerName, $docName);
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            throw new RuntimeException('Direct Windows USB spooler printing requires a Windows host.');
        }

        $scriptPath = base_path('scripts' . DIRECTORY_SEPARATOR . 'windows-raw-print.ps1');
        if (! is_file($scriptPath)) {
            throw new RuntimeException('Windows raw print helper script is missing.');
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'spotpos_escpos_');
        if ($tmpFile === false) {
            throw new RuntimeException('Unable to create temporary print spool file.');
        }

        try {
            if (file_put_contents($tmpFile, $escPosPayload) === false) {
                throw new RuntimeException('Unable to write print payload to temporary spool file.');
            }

            $powershellExe = $this->resolveWindowsPowerShellPath();
            $env = $this->buildWindowsProcessEnv();

            $command = [
                $powershellExe,
                '-NoProfile',
                '-NonInteractive',
                '-ExecutionPolicy',
                'Bypass',
                '-File',
                $scriptPath,
                '-PrinterName',
                $printerName,
                '-PayloadFile',
                $tmpFile,
                '-DocName',
                $docName,
            ];

            $process = new Process($command, base_path(), $env);
            $process->setTimeout(15);
            $process->run();

            if (! $process->isSuccessful()) {
                $err = trim($process->getErrorOutput() ?: $process->getOutput());
                throw new RuntimeException($err !== '' ? $err : 'Windows printer spooler failed.');
            }

            $out = trim($process->getOutput());
            if (str_starts_with($out, 'OK:')) {
                return trim(substr($out, 3));
            }

            return $printerName;
        } finally {
            @unlink($tmpFile);
        }
    }

    private function resolveWindowsPowerShellPath(): string
    {
        $systemRoot = rtrim((string) (getenv('SystemRoot') ?: getenv('WINDIR') ?: 'C:\\Windows'), '\\/');
        $candidates = [
            $systemRoot . '\\System32\\WindowsPowerShell\\v1.0\\powershell.exe',
            $systemRoot . '\\Sysnative\\WindowsPowerShell\\v1.0\\powershell.exe',
            $systemRoot . '\\SysWOW64\\WindowsPowerShell\\v1.0\\powershell.exe',
            'C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return 'powershell.exe';
    }

    /**
     * Ensure Windows system environment variables (PATH, SystemRoot, TEMP) are present
     * even when Apache/XAMPP runs with variables_order="GPCS".
     *
     * @return array<string, string>
     */
    private function buildWindowsProcessEnv(): array
    {
        $systemRoot = rtrim((string) (getenv('SystemRoot') ?: getenv('WINDIR') ?: 'C:\\Windows'), '\\/');
        $tempDir = (string) (getenv('TEMP') ?: getenv('TMP') ?: sys_get_temp_dir());
        $existingPath = (string) (getenv('PATH') ?: getenv('Path') ?: '');

        $requiredPaths = [
            $systemRoot . '\\System32',
            $systemRoot,
            $systemRoot . '\\System32\\Wbem',
            $systemRoot . '\\System32\\WindowsPowerShell\\v1.0',
        ];

        $mergedPath = implode(';', array_filter(array_unique(array_merge(
            $requiredPaths,
            $existingPath !== '' ? explode(';', $existingPath) : []
        ))));

        $env = [];
        foreach (['SystemDrive', 'SystemRoot', 'WINDIR', 'COMSPEC', 'PATHEXT', 'TEMP', 'TMP', 'USERPROFILE', 'ProgramData', 'ALLUSERSPROFILE'] as $key) {
            $val = getenv($key);
            if (is_string($val) && $val !== '') {
                $env[$key] = $val;
            }
        }

        $env['SystemRoot'] = $env['SystemRoot'] ?? $systemRoot;
        $env['WINDIR'] = $env['WINDIR'] ?? $systemRoot;
        $env['COMSPEC'] = $env['COMSPEC'] ?? ($systemRoot . '\\System32\\cmd.exe');
        $env['TEMP'] = $env['TEMP'] ?? $tempDir;
        $env['TMP'] = $env['TMP'] ?? $tempDir;
        $env['PATH'] = $mergedPath;

        return $env;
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
        $width = $config['paper_width'] >= 80 ? 48 : 32;
        $divider = str_repeat('-', $width);

        $esc = "\x1B";
        $gs = "\x1D";

        $lines = [];
        $lines[] = $esc . '@' . $esc . 'a' . "\x01"; // Initialize printer + Center align
        $lines[] = $esc . 'E' . "\x01" . strtoupper($shopName) . $esc . 'E' . "\x00";
        if ($order->event) {
            $lines[] = $esc . 'E' . "\x01" . strtoupper($this->sanitizeEscPosText($order->event->name)) . $esc . 'E' . "\x00";
            $lines[] = strtoupper($this->sanitizeEscPosText($order->event->place)) . ' (' . $this->sanitizeEscPosText($order->event->code) . ')';
        }
        if ($isReprint) {
            $lines[] = $esc . 'E' . "\x01" . '*** REPRINT ***' . $esc . 'E' . "\x00";
        }
        $lines[] = $divider;
        $lines[] = 'ORDER TOKEN';
        $lines[] = $gs . '!' . "\x11" . $esc . 'E' . "\x01" . $this->sanitizeEscPosText($token->token_number) . $esc . 'E' . "\x00" . $gs . '!' . "\x00";
        $lines[] = $divider;
        $lines[] = $esc . 'a' . "\x00"; // Left align

        if ($order->event) {
            foreach ($this->formatEscPosMetaRow('Event', $order->event->name, $width) as $line) {
                $lines[] = $line;
            }
            foreach ($this->formatEscPosMetaRow('City', $order->event->place, $width) as $line) {
                $lines[] = $line;
            }
        }
        foreach ($this->formatEscPosMetaRow('Order No', $order->order_number, $width) as $line) {
            $lines[] = $line;
        }
        foreach ($this->formatEscPosMetaRow('Customer', $order->customer_name, $width) as $line) {
            $lines[] = $line;
        }
        foreach ($this->formatEscPosMetaRow('Date', $token->issued_at->format('d M Y, h:i A'), $width) as $line) {
            $lines[] = $line;
        }
        foreach ($this->formatEscPosMetaRow('Payment', $order->payment_status === 'success' ? 'PAID' : strtoupper((string) $order->payment_status), $width) as $line) {
            $lines[] = $line;
        }

        $lines[] = $divider;

        $qtyCol = 6;
        $nameCol = max(16, $width - $qtyCol - 1);
        $lines[] = $esc . 'E' . "\x01" . sprintf("%-{$nameCol}s %{$qtyCol}s", 'ITEM', 'QTY') . $esc . 'E' . "\x00";
        $lines[] = $divider;

        foreach ($order->items as $item) {
            $cleanName = $this->sanitizeEscPosText($item->product_name);
            $wrapped = explode("\n", wordwrap($cleanName !== '' ? $cleanName : 'Item', $nameCol, "\n", true));
            $qtyLabel = 'x' . $item->quantity;

            foreach ($wrapped as $idx => $part) {
                if ($idx === 0) {
                    $lines[] = sprintf("%-{$nameCol}s %{$qtyCol}s", $part, $qtyLabel);
                } else {
                    $lines[] = $part;
                }
            }
        }

        $lines[] = $divider;
        $lines[] = $this->formatEscPosTotalRow('Total Items:', (string) $order->total_products, $width);
        $lines[] = $esc . 'E' . "\x01" . $this->formatEscPosTotalRow('Total Paid:', 'INR ' . number_format((float) $order->total_amount, 2), $width) . $esc . 'E' . "\x00";

        if (! empty($order->notes)) {
            $lines[] = $divider;
            foreach ($this->formatEscPosMetaRow('Note', (string) $order->notes, $width) as $line) {
                $lines[] = $line;
            }
        }

        $lines[] = $divider;
        $lines[] = $esc . 'a' . "\x01" . 'Please collect your order at counter.';
        $lines[] = $esc . 'E' . "\x01" . 'Thank you for your order!' . $esc . 'E' . "\x00" . "\n\n\n\n\n\n";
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
        $width = $config['paper_width'] >= 80 ? 48 : 32;
        $divider = str_repeat('-', $width);

        $esc = "\x1B";
        $gs = "\x1D";

        $lines = [];
        $lines[] = $esc . '@' . $esc . 'a' . "\x01";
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
            foreach ($this->formatEscPosMetaRow('Event', $order->event->name . ' (' . $order->event->code . ')', $width) as $line) {
                $lines[] = $line;
            }
        }
        foreach ($this->formatEscPosMetaRow('Order', $order->order_number, $width) as $line) {
            $lines[] = $line;
        }
        foreach ($this->formatEscPosMetaRow('Token', (string) ($order->token_number ?? 'Pending'), $width) as $line) {
            $lines[] = $line;
        }
        foreach ($this->formatEscPosMetaRow('Customer', $order->customer_name . ' (' . $order->customer_mobile . ')', $width) as $line) {
            $lines[] = $line;
        }
        foreach ($this->formatEscPosMetaRow('Date', $order->ordered_at->format('d M Y, h:i A'), $width) as $line) {
            $lines[] = $line;
        }
        $lines[] = $divider;

        $qtyCol = 4;
        $rateCol = $width >= 48 ? 8 : 7;
        $amtCol = $width >= 48 ? 9 : 8;
        $nameCol = max(10, $width - $qtyCol - $rateCol - $amtCol - 3);
        $lines[] = $esc . 'E' . "\x01" . sprintf("%-{$nameCol}s %{$qtyCol}s %{$rateCol}s %{$amtCol}s", 'ITEM', 'QTY', 'RATE', 'AMT') . $esc . 'E' . "\x00";
        $lines[] = $divider;

        foreach ($order->items as $item) {
            $cleanName = $this->sanitizeEscPosText($item->product_name);
            $wrapped = explode("\n", wordwrap($cleanName !== '' ? $cleanName : 'Item', $nameCol, "\n", true));
            foreach ($wrapped as $idx => $part) {
                if ($idx === 0) {
                    $lines[] = sprintf(
                        "%-{$nameCol}s %{$qtyCol}s %{$rateCol}s %{$amtCol}s",
                        $part,
                        $item->quantity . 'x',
                        number_format((float) $item->unit_price, 2),
                        number_format((float) $item->line_total, 2)
                    );
                } else {
                    $lines[] = $part;
                }
            }
        }

        $lines[] = $divider;
        $lines[] = $this->formatEscPosTotalRow('Subtotal:', number_format((float) $order->subtotal, 2), $width);
        $lines[] = $this->formatEscPosTotalRow('Discount:', '-' . number_format((float) $order->discount_amount, 2), $width);
        $lines[] = $this->formatEscPosTotalRow('GST:', number_format((float) $order->gst_amount, 2), $width);
        $lines[] = $esc . 'E' . "\x01" . $this->formatEscPosTotalRow('TOTAL (INR):', number_format((float) $order->total_amount, 2), $width) . $esc . 'E' . "\x00";
        $lines[] = $divider;
        $lines[] = 'Payment Status: ' . strtoupper($this->sanitizeEscPosText($order->payment_status));
        $lines[] = "\n" . $esc . 'a' . "\x01" . 'Thank you for your order!' . "\n\n\n\n";
        $lines[] = $gs . 'V' . "\x01";

        return implode("\n", $lines);
    }

    /**
     * @return array<int, string>
     */
    private function formatEscPosMetaRow(string $label, string $value, int $width): array
    {
        $prefix = str_pad($label, 8, ' ') . ' : ';
        $cleanValue = $this->sanitizeEscPosText($value);
        if ($cleanValue === '') {
            $cleanValue = '-';
        }
        $valWidth = max(12, $width - strlen($prefix));
        $wrapped = explode("\n", wordwrap($cleanValue, $valWidth, "\n", true));
        $indent = str_repeat(' ', strlen($prefix));

        $rows = [];
        foreach ($wrapped as $idx => $part) {
            $rows[] = ($idx === 0 ? $prefix : $indent) . $part;
        }

        return $rows;
    }

    private function formatEscPosTotalRow(string $label, string $value, int $width): string
    {
        $valLen = strlen($value);
        $labelWidth = max(10, $width - $valLen - 1);

        return sprintf("%-{$labelWidth}s %{$valLen}s", $label, $value);
    }

    /**
     * Strip ASCII control characters and transliterate non-ASCII characters (e.g. ₹, —)
     * so ESC/POS thermal printers align fixed-width columns cleanly without mojibake.
     */
    private function sanitizeEscPosText(string $value): string
    {
        $normalized = str_replace(
            ['₹', '—', '–', '•', '“', '”', '‘', '’'],
            ['INR ', '-', '-', '*', '"', '"', "'", "'"],
            $value
        );
        if (function_exists('iconv')) {
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $normalized);
            if ($ascii !== false) {
                $normalized = $ascii;
            }
        }
        $stripped = preg_replace('/[^\x20-\x7E]/', ' ', $normalized) ?? '';

        return trim(preg_replace('/\s+/', ' ', $stripped) ?? '');
    }
}
