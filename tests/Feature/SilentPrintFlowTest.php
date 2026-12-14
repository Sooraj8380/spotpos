<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrinterJob;
use App\Models\Token;
use App\Models\User;
use App\Services\ThermalPrinterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class SilentPrintFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_auto_mode_never_triggers_browser_print_popup_and_queues_for_silent_connector(): void
    {
        config(['services.thermal_printer.direct_windows_supported' => false]);

        $event = Event::create([
            'code' => 'EVT-SILENT01',
            'token_prefix' => 'TKN',
            'name' => 'Bengaluru Coffee Pop-up',
            'place' => 'Bengaluru',
            'address' => 'MG Road',
            'phone_number' => '9876543210',
            'qr_payload' => 'https://localhost/shop?event=EVT-SILENT01',
            'is_active' => true,
            'printer_mode' => Event::PRINTER_MODE_AUTO,
            'printer_name' => 'POS-80C',
            'printer_paper_width' => 80,
            'printer_auto_print' => true,
        ]);

        $order = Order::create([
            'event_id' => $event->id,
            'order_number' => 'ORD-20261211-0001',
            'token_number' => 'TKN-001',
            'customer_name' => 'Test Customer',
            'customer_mobile' => '9876543210',
            'total_products' => 1,
            'subtotal' => 100.00,
            'gst_amount' => 5.00,
            'discount_amount' => 0.00,
            'total_amount' => 105.00,
            'payment_status' => Payment::STATUS_SUCCESS,
            'order_status' => Order::STATUS_PAID,
            'ordered_at' => now(),
            'paid_at' => now(),
        ]);

        $token = Token::create([
            'order_id' => $order->id,
            'event_id' => $event->id,
            'token_number' => 'TKN-001',
            'token_scope' => 'event',
            'token_date' => today(),
            'sequence_number' => 1,
            'status' => Token::STATUS_ACTIVE,
            'issued_at' => now(),
            'printed_count' => 0,
        ]);

        /** @var ThermalPrinterService $printerService */
        $printerService = app(ThermalPrinterService::class);
        $config = $printerService->resolvePrinterConfigForEvent($event);

        $this->assertSame('windows_usb', $config['driver']);
        $this->assertFalse($printerService->shouldUseBrowserAutoPrint($event, $config));

        $job = $printerService->printTokenReceipt($order, $token, false);

        $this->assertSame(PrinterJob::DISPATCH_SPOT_PULL, $job->dispatch_mode);
        $this->assertSame(PrinterJob::STATUS_PENDING, $job->status);
        $this->assertSame('usb', $job->printer_connection);
        $this->assertNotEmpty($job->payload);

        $agentKey = $event->ensurePrintAgentKey();

        $queueRes = $this->withHeaders([
            'X-Stall-Print-Key' => $agentKey,
            'Accept' => 'application/json',
        ])->get('/api/v1/stall-print/queue?event=' . urlencode($event->code));

        $queueRes->assertOk()
            ->assertJsonCount(1, 'jobs')
            ->assertJsonPath('jobs.0.id', $job->id)
            ->assertJsonPath('jobs.0.token_number', 'TKN-001');

        $this->assertTrue($printerService->isUsbAgentOnline($event->id));

        $ackRes = $this->withHeaders([
            'X-Stall-Print-Key' => $agentKey,
            'Accept' => 'application/json',
        ])->postJson("/api/v1/stall-print/jobs/{$job->id}/ack", [
            'status' => 'success',
            'printer_name' => 'POS-80C',
        ]);

        $ackRes->assertOk()->assertJsonPath('job.status', PrinterJob::STATUS_SUCCESS);

        $this->assertSame(1, $token->fresh()->printed_count);
        $this->assertSame(PrinterJob::STATUS_SUCCESS, $job->fresh()->status);
    }

    public function test_admin_can_download_connector_zip_and_queue_test_print(): void
    {
        config(['services.thermal_printer.direct_windows_supported' => false]);

        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('Password@123'),
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);

        $event = Event::create([
            'code' => 'EVT-TEST02',
            'token_prefix' => 'TKN',
            'name' => 'Test Stall',
            'place' => 'Chennai',
            'address' => 'Anna Nagar',
            'phone_number' => '9876543210',
            'qr_payload' => 'https://localhost/shop?event=EVT-TEST02',
            'is_active' => true,
            'printer_mode' => Event::PRINTER_MODE_AUTO,
            'printer_name' => 'POS-80C',
            'printer_paper_width' => 80,
            'printer_auto_print' => true,
        ]);

        $downloadRes = $this->actingAs($admin)
            ->get(route('admin.stall.print-agent.download', ['event_id' => $event->id]));

        $downloadRes->assertOk();
        $this->assertSame('application/zip', $downloadRes->headers->get('Content-Type'));

        $tmpZip = tempnam(sys_get_temp_dir(), 'test_connector_');
        file_put_contents($tmpZip, $downloadRes->getContent());
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmpZip) === true);
        $this->assertNotFalse($zip->locateName('Install-and-Start-Printer.bat'));
        $this->assertNotFalse($zip->locateName('Uninstall-Printer-Agent.bat'));
        $batContent = $zip->getFromName('Install-and-Start-Printer.bat');
        $this->assertIsString($batContent);
        $this->assertStringContainsString('::SPOTPOS_PAYLOAD_BEGIN', $batContent);
        $this->assertStringContainsString('::SPOTPOS_PAYLOAD_END', $batContent);
        foreach (preg_split("/\r\n|\n|\r/", $batContent) as $line) {
            $this->assertLessThan(1000, strlen($line), 'Batch line exceeds safe cmd.exe limit.');
        }
        $zip->close();
        @unlink($tmpZip);

        $testRes = $this->actingAs($admin)
            ->postJson(route('admin.stall.print-test', ['event_id' => $event->id]));

        $testRes->assertOk()->assertJsonPath('status', 'queued');

        $agentKey = $event->ensurePrintAgentKey();
        $queueRes = $this->withHeaders([
            'X-Stall-Print-Key' => $agentKey,
            'Accept' => 'application/json',
        ])->get('/api/v1/stall-print/queue?event=' . urlencode($event->code));

        $queueRes->assertOk()
            ->assertJsonCount(1, 'jobs')
            ->assertJsonPath('jobs.0.is_test', true)
            ->assertJsonPath('jobs.0.token_number', 'TEST-PRINT');

        $ackUrl = $queueRes->json('jobs.0.ack_url');
        $this->assertNotEmpty($ackUrl);

        $testAckRes = $this->withHeaders([
            'X-Stall-Print-Key' => $agentKey,
            'Accept' => 'application/json',
        ])->postJson($ackUrl, [
            'status' => 'success',
            'printer_name' => 'POS-80C',
        ]);

        $testAckRes->assertOk()->assertJsonPath('status', 'ok');
    }

    public function test_token_receipt_shows_only_larger_shop_name_above_token_section(): void
    {
        app(\App\Services\SettingService::class)->set('shop_name', 'My Brew House');

        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'receipt-admin@example.com',
            'password' => bcrypt('Password@123'),
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);

        $event = Event::create([
            'code' => 'EVT-HDR01',
            'token_prefix' => 'TKN',
            'name' => 'Bengaluru Coffee Pop-up',
            'place' => 'Bengaluru',
            'address' => 'MG Road',
            'phone_number' => '9876543210',
            'qr_payload' => 'https://localhost/shop?event=EVT-HDR01',
            'is_active' => true,
            'printer_mode' => Event::PRINTER_MODE_AUTO,
            'printer_name' => 'POS-80C',
            'printer_paper_width' => 80,
            'printer_auto_print' => true,
        ]);

        $order = Order::create([
            'event_id' => $event->id,
            'order_number' => 'ORD-20261214-0001',
            'token_number' => 'TKN-001',
            'customer_name' => 'Test Customer',
            'customer_mobile' => '9876543210',
            'total_products' => 1,
            'subtotal' => 100.00,
            'gst_amount' => 5.00,
            'discount_amount' => 0.00,
            'total_amount' => 105.00,
            'payment_status' => Payment::STATUS_SUCCESS,
            'order_status' => Order::STATUS_PAID,
            'ordered_at' => now(),
            'paid_at' => now(),
        ]);

        $token = Token::create([
            'order_id' => $order->id,
            'event_id' => $event->id,
            'token_number' => 'TKN-001',
            'token_scope' => 'event',
            'token_date' => today(),
            'sequence_number' => 1,
            'status' => Token::STATUS_ACTIVE,
            'issued_at' => now(),
            'printed_count' => 0,
        ]);

        /** @var ThermalPrinterService $printerService */
        $printerService = app(ThermalPrinterService::class);
        $escPos = $printerService->buildEscPosTokenReceipt($order, $token, true);

        $topSection = strstr($escPos, 'ORDER TOKEN', true);
        $this->assertIsString($topSection);
        $this->assertStringContainsString("\x1D!\x11\x1BE\x01MY BREW HOUSE\x1BE\x00\x1D!\x00", $topSection);
        $this->assertStringNotContainsString('BENGALURU COFFEE POP-UP', $topSection);
        $this->assertStringNotContainsString('EVT-HDR01', $topSection);
        $this->assertStringNotContainsString('REPRINT', $escPos);

        $afterToken = strstr($escPos, 'ORDER TOKEN');
        $this->assertIsString($afterToken);
        $this->assertStringContainsString('TKN-001', $afterToken);
        $this->assertStringContainsString('Bengaluru Coffee Pop-up', $afterToken);
        $this->assertStringContainsString('ORD-20261214-0001', $afterToken);

        $htmlRes = $this->actingAs($admin)->get(route('admin.tokens.receipt', ['token' => $token, 'reprint' => 1]));
        $htmlRes->assertOk();
        $html = $htmlRes->getContent();
        $this->assertIsString($html);

        $htmlHeader = strstr($html, '<div class="center token-label">ORDER TOKEN</div>', true);
        $this->assertIsString($htmlHeader);
        $this->assertStringContainsString('<div class="center shop-name">MY BREW HOUSE</div>', $htmlHeader);
        $this->assertStringNotContainsString('BENGALURU COFFEE POP-UP', $htmlHeader);
        $this->assertStringNotContainsString('EVT-HDR01', $htmlHeader);
        $this->assertStringContainsString('font-size: 20px;', $htmlHeader);
        $this->assertStringNotContainsString('REPRINT', $html);
        $this->assertStringContainsString('TKN-001', $html);
        $this->assertStringContainsString('Bengaluru Coffee Pop-up', $html);
    }
}
