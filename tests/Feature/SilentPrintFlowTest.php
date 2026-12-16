<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PrinterJob;
use App\Models\Token;
use App\Models\User;
use App\Services\ThermalPrinterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $this->assertStringContainsString("\x1D\x76\x30\x00", (string) $job->payload);

        $rawDbPayload = (string) DB::table('printer_jobs')->where('id', $job->id)->value('payload');
        $this->assertStringStartsWith('base64:', $rawDbPayload);
        $this->assertSame(0, preg_match('/[\x80-\xFF]/', $rawDbPayload));

        $agentKey = $event->ensurePrintAgentKey();

        $queueRes = $this->withHeaders([
            'X-Stall-Print-Key' => $agentKey,
            'Accept' => 'application/json',
        ])->get('/api/v1/stall-print/queue?event=' . urlencode($event->code));

        $queueRes->assertOk()
            ->assertJsonCount(1, 'jobs')
            ->assertJsonPath('jobs.0.id', $job->id)
            ->assertJsonPath('jobs.0.token_number', 'TKN-001');

        $decodedAgentBytes = base64_decode((string) $queueRes->json('jobs.0.payload_base64'), true);
        $this->assertSame($job->fresh()->payload, $decodedAgentBytes);
        $this->assertStringContainsString("\x1D\x76\x30\x00", (string) $decodedAgentBytes);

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

        OrderItem::create([
            'order_id' => $order->id,
            'product_name' => 'Filter Coffee',
            'unit_price' => 100.00,
            'gst_percentage' => 5.00,
            'discount_percentage' => 0.00,
            'quantity' => 1,
            'discount_amount' => 0.00,
            'gst_amount' => 5.00,
            'line_total' => 105.00,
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
        $logoPos = strpos($topSection, "\x1D\x76\x30\x00\x1E\x00");
        $this->assertNotFalse($logoPos);
        $this->assertStringNotContainsString('MY BREW HOUSE', $topSection);
        $this->assertStringNotContainsString('BENGALURU COFFEE POP-UP', $topSection);
        $this->assertStringNotContainsString('EVT-HDR01', $topSection);
        $this->assertStringNotContainsString('REPRINT', $escPos);

        $expectedDateTime = $token->issued_at->format('d M Y, h:i A');
        $highlightedDateEscPos = "\x1D!\x01\x1BE\x01{$expectedDateTime}\x1BE\x00\x1D!\x00";

        $afterToken = strstr($escPos, 'ORDER TOKEN');
        $this->assertIsString($afterToken);
        $this->assertStringContainsString('TKN-001', $afterToken);
        $this->assertStringContainsString($highlightedDateEscPos, $afterToken);
        $this->assertStringContainsString("TKN-001\x1BE\x00\x1D!\x00\n\n{$highlightedDateEscPos}", $afterToken);
        $this->assertLessThan(strpos($afterToken, $highlightedDateEscPos), strpos($afterToken, 'TKN-001'));
        $this->assertLessThan(strpos($afterToken, 'Bengaluru Coffee Pop-up'), strpos($afterToken, $highlightedDateEscPos));
        $this->assertStringNotContainsString('Date     :', $afterToken);
        $this->assertStringContainsString('Bengaluru Coffee Pop-up', $afterToken);
        $this->assertStringContainsString('ORD-20261214-0001', $afterToken);
        $this->assertStringContainsString(str_repeat('-', 48), $afterToken);
        $this->assertStringNotContainsString(str_repeat('-', 49), $afterToken);
        $this->assertMatchesRegularExpression('/ITEM\s+QTY\s+PRICE/', $afterToken);
        $this->assertMatchesRegularExpression('/Filter Coffee\s+x1\s+100\.00/', $afterToken);
        $this->assertMatchesRegularExpression('/Total Items:\s+1/', $afterToken);
        $this->assertMatchesRegularExpression('/Subtotal:\s+100\.00/', $afterToken);
        $this->assertMatchesRegularExpression('/GST: 40%\s+5\.00/', $afterToken);
        $this->assertMatchesRegularExpression('/Total Paid:\s+INR 105\.00/', $afterToken);
        $this->assertStringContainsString("Please collect your order at the counter as per\nyour token number.", $afterToken);

        $thanksPos = strpos($afterToken, 'Thank you for your order!');
        $this->assertNotFalse($thanksPos);
        $afterThanks = substr($afterToken, $thanksPos);
        $this->assertStringContainsString("\x1D\x76\x30\x00\x1E\x00", $afterThanks);
        $escPosBrandingPos = strpos($afterThanks, "\x1D\x76\x30\x00\x1E\x00");
        $escPosQuotePos = strpos($afterThanks, "A Visionary Mind.\nAn Innovative Approach.\nA Lasting Impact.");
        $this->assertNotFalse($escPosBrandingPos);
        $this->assertNotFalse($escPosQuotePos);
        $this->assertLessThan($escPosQuotePos, $escPosBrandingPos);

        $htmlRes = $this->actingAs($admin)->get(route('admin.tokens.receipt', ['token' => $token, 'reprint' => 1]));
        $htmlRes->assertOk();
        $html = $htmlRes->getContent();
        $this->assertIsString($html);

        $htmlHeader = strstr($html, '<div class="center token-label">ORDER TOKEN</div>', true);
        $this->assertIsString($htmlHeader);
        $htmlLogoPos = strpos($htmlHeader, 'class="shop-logo"');
        $this->assertNotFalse($htmlLogoPos);
        $this->assertStringNotContainsString('MY BREW HOUSE', $htmlHeader);
        $this->assertStringNotContainsString('class="center shop-name"', $htmlHeader);
        $this->assertStringContainsString('src="data:image/png;base64,', $htmlHeader);
        $this->assertStringNotContainsString('BENGALURU COFFEE POP-UP', $htmlHeader);
        $this->assertStringNotContainsString('EVT-HDR01', $htmlHeader);
        $this->assertStringContainsString('margin: 8px 0 4px;', $html);
        $this->assertStringNotContainsString('REPRINT', $html);
        $this->assertStringContainsString('TKN-001', $html);
        $this->assertStringContainsString('<span class="token-datetime">' . $expectedDateTime . '</span>', $html);
        $this->assertLessThan(
            strpos($html, '<span class="token-datetime">' . $expectedDateTime . '</span>'),
            strpos($html, '<div class="token-box">TKN-001</div>')
        );
        $this->assertLessThan(
            strpos($html, '<table class="meta-table">'),
            strpos($html, '<span class="token-datetime">' . $expectedDateTime . '</span>')
        );
        $this->assertStringNotContainsString('<td class="meta-label">Date</td>', $html);
        $this->assertStringContainsString('Bengaluru Coffee Pop-up', $html);
        $this->assertStringContainsString('<th class="price-col">PRICE</th>', $html);
        $this->assertStringContainsString('<td class="price-col">100.00</td>', $html);
        $this->assertStringContainsString('padding: 3mm 3mm 11mm;', $html);
        $this->assertStringContainsString('<td>Subtotal:</td>', $html);
        $this->assertStringContainsString('<td class="right">100.00</td>', $html);
        $this->assertStringContainsString('<td>GST: 40%</td>', $html);
        $this->assertStringContainsString('<td class="right">5.00</td>', $html);
        $this->assertStringContainsString('<div class="footer-msg">Please collect your order at the counter as per your token number.</div>', $html);

        $htmlThanksPos = strpos($html, '<div class="footer-thanks">Thank you for your order!</div>');
        $htmlBrandingPos = strpos($html, 'class="footer-branding-img"');
        $htmlQuotePos = strpos($html, 'class="footer-quote"');
        $this->assertNotFalse($htmlThanksPos);
        $this->assertNotFalse($htmlBrandingPos);
        $this->assertNotFalse($htmlQuotePos);
        $this->assertLessThan($htmlBrandingPos, $htmlThanksPos);
        $this->assertLessThan($htmlQuotePos, $htmlBrandingPos);
        $this->assertStringContainsString('<div>A Visionary Mind.</div>', $html);
        $this->assertStringContainsString('<div>An Innovative Approach.</div>', $html);
        $this->assertStringContainsString('<div>A Lasting Impact.</div>', $html);

        $showJsonRes = $this->actingAs($admin)->getJson(route('admin.tokens.show', $token));
        $showJsonRes->assertOk()
            ->assertJsonPath('order.subtotal', '100.00')
            ->assertJsonPath('order.gst_amount', '5.00')
            ->assertJsonPath('order.total_amount', '105.00')
            ->assertJsonPath('order.items.0.line_subtotal', '100.00')
            ->assertJsonPath('order.items.0.line_total', '105.00');
        $this->assertStringStartsWith('data:image/png;base64,', (string) $showJsonRes->json('logo_url'));
        $this->assertStringStartsWith('data:image/png;base64,', (string) $showJsonRes->json('branding_image_url'));

        // Verify 58mm roll scales raster logo down cleanly to 176px (22 bytes/row) and uses full symmetric width (32 cols)
        $event->update(['printer_paper_width' => 58]);
        $escPos58 = $printerService->buildEscPosTokenReceipt($order->fresh('event'), $token, false);
        $this->assertStringContainsString("\x1D\x76\x30\x00\x16\x00", $escPos58);
        $thanksPos58 = strpos($escPos58, 'Thank you for your order!');
        $this->assertNotFalse($thanksPos58);
        $afterThanks58 = substr($escPos58, $thanksPos58);
        $this->assertStringContainsString("\x1D\x76\x30\x00\x16\x00", $afterThanks58);
        $escPosBrandingPos58 = strpos($afterThanks58, "\x1D\x76\x30\x00\x16\x00");
        $escPosQuotePos58 = strpos($afterThanks58, "A Visionary Mind.\nAn Innovative Approach.\nA Lasting Impact.");
        $this->assertNotFalse($escPosBrandingPos58);
        $this->assertNotFalse($escPosQuotePos58);
        $this->assertLessThan($escPosQuotePos58, $escPosBrandingPos58);
        $this->assertStringContainsString($highlightedDateEscPos, $escPos58);
        $this->assertStringNotContainsString('Date     :', $escPos58);
        $this->assertStringContainsString(str_repeat('-', 32), $escPos58);
        $this->assertStringNotContainsString(str_repeat('-', 33), $escPos58);
        $this->assertMatchesRegularExpression('/Filter Coffee\s+x1\s+100\.00/', $escPos58);
        $this->assertMatchesRegularExpression('/Subtotal:\s+100\.00/', $escPos58);
        $this->assertMatchesRegularExpression('/GST: 40%\s+5\.00/', $escPos58);
        $this->assertMatchesRegularExpression('/Total Paid:\s+INR 105\.00/', $escPos58);
        $this->assertStringContainsString("Please collect your order at the\ncounter as per your token\nnumber.", $escPos58);
    }

    public function test_admin_settings_can_toggle_printing_logo_image_in_token_bill(): void
    {
        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'settings-admin@example.com',
            'password' => bcrypt('Password@123'),
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);

        $event = Event::create([
            'code' => 'EVT-LOGO01',
            'token_prefix' => 'TKN',
            'name' => 'Logo Toggle Stall',
            'place' => 'Bengaluru',
            'address' => 'MG Road',
            'phone_number' => '9876543210',
            'qr_payload' => 'https://localhost/shop?event=EVT-LOGO01',
            'is_active' => true,
            'printer_mode' => Event::PRINTER_MODE_AUTO,
            'printer_name' => 'POS-80C',
            'printer_paper_width' => 80,
            'printer_auto_print' => true,
        ]);

        $order = Order::create([
            'event_id' => $event->id,
            'order_number' => 'ORD-20261214-0002',
            'token_number' => 'TKN-002',
            'customer_name' => 'Logo Test',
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
            'token_number' => 'TKN-002',
            'token_scope' => 'event',
            'token_date' => today(),
            'sequence_number' => 2,
            'status' => Token::STATUS_ACTIVE,
            'issued_at' => now(),
            'printed_count' => 0,
        ]);

        $settingsRes = $this->actingAs($admin)->get(route('admin.settings.index'));
        $settingsRes->assertOk();
        $settingsRes->assertSee('id="settingsPrinterFieldsRow"', false);
        $settingsRes->assertSee('id="printer_print_logo"', false);

        // Disable logo printing via Settings
        $disableRes = $this->actingAs($admin)->put(route('admin.settings.update'), [
            'shop_name' => 'Crocodile Cafe',
            'currency_symbol' => '₹',
            'printer_driver' => 'auto',
            'printer_name' => 'POS-80C',
            'printer_port' => 9100,
            'printer_paper_width' => 80,
            'printer_auto_print' => '1',
            'printer_print_logo' => '0',
        ]);
        $disableRes->assertRedirect();

        /** @var ThermalPrinterService $printerService */
        $printerService = app(ThermalPrinterService::class);
        $this->assertFalse($printerService->shouldPrintTokenLogo());

        $escPosDisabled = $printerService->buildEscPosTokenReceipt($order, $token, false);
        $disabledHeader = strstr($escPosDisabled, 'ORDER TOKEN', true);
        $this->assertIsString($disabledHeader);
        $this->assertStringNotContainsString("\x1D\x76\x30\x00", $disabledHeader);

        $htmlDisabled = $this->actingAs($admin)->get(route('admin.tokens.receipt', $token));
        $htmlDisabled->assertOk();
        $this->assertStringNotContainsString('class="shop-logo"', (string) $htmlDisabled->getContent());
        $this->assertStringContainsString('class="footer-branding-img"', (string) $htmlDisabled->getContent());

        $jsonDisabled = $this->actingAs($admin)->getJson(route('admin.tokens.show', $token));
        $jsonDisabled->assertOk()->assertJsonPath('logo_url', null);
        $this->assertStringStartsWith('data:image/png;base64,', (string) $jsonDisabled->json('branding_image_url'));

        // Re-enable logo printing via Settings
        $enableRes = $this->actingAs($admin)->put(route('admin.settings.update'), [
            'shop_name' => 'Crocodile Cafe',
            'currency_symbol' => '₹',
            'printer_driver' => 'auto',
            'printer_name' => 'POS-80C',
            'printer_port' => 9100,
            'printer_paper_width' => 80,
            'printer_auto_print' => '1',
            'printer_print_logo' => '1',
        ]);
        $enableRes->assertRedirect();

        $this->assertTrue($printerService->shouldPrintTokenLogo());
        $escPosEnabled = $printerService->buildEscPosTokenReceipt($order, $token, false);
        $enabledHeader = strstr($escPosEnabled, 'ORDER TOKEN', true);
        $this->assertIsString($enabledHeader);
        $this->assertStringContainsString("\x1D\x76\x30\x00", $enabledHeader);
    }

    public function test_token_receipt_shows_discounted_pre_gst_item_prices_and_subtotal_gst_total_without_discount_row(): void
    {
        $admin = User::create([
            'name' => 'Receipt Admin',
            'email' => 'discount-receipt-admin@example.com',
            'password' => bcrypt('Password@123'),
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);

        $event = Event::create([
            'code' => 'EVT-DISC01',
            'token_prefix' => 'TKN',
            'name' => 'Discount Test Stall',
            'place' => 'Bengaluru',
            'address' => 'MG Road',
            'phone_number' => '9876543210',
            'qr_payload' => 'https://localhost/shop?event=EVT-DISC01',
            'is_active' => true,
            'printer_mode' => Event::PRINTER_MODE_AUTO,
            'printer_name' => 'POS-80C',
            'printer_paper_width' => 80,
            'printer_auto_print' => true,
        ]);

        // Product 1: 200.00 with 10% discount => 180.00 taxable + 5% GST (9.00) = 189.00
        // Product 2: 100.00 x 2 with 0% discount => 200.00 taxable + 5% GST (10.00) = 210.00
        $order = Order::create([
            'event_id' => $event->id,
            'order_number' => 'ORD-20261214-0099',
            'token_number' => 'TKN-099',
            'customer_name' => 'Discount Customer',
            'customer_mobile' => '9876543210',
            'total_products' => 3,
            'subtotal' => 400.00,
            'discount_amount' => 20.00,
            'gst_amount' => 19.00,
            'total_amount' => 399.00,
            'payment_status' => Payment::STATUS_SUCCESS,
            'order_status' => Order::STATUS_PAID,
            'ordered_at' => now(),
            'paid_at' => now(),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_name' => 'Cold Brew',
            'unit_price' => 200.00,
            'gst_percentage' => 5.00,
            'discount_percentage' => 10.00,
            'quantity' => 1,
            'discount_amount' => 20.00,
            'gst_amount' => 9.00,
            'line_total' => 189.00,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_name' => 'Butter Croissant',
            'unit_price' => 100.00,
            'gst_percentage' => 5.00,
            'discount_percentage' => 0.00,
            'quantity' => 2,
            'discount_amount' => 0.00,
            'gst_amount' => 10.00,
            'line_total' => 210.00,
        ]);

        $token = Token::create([
            'order_id' => $order->id,
            'event_id' => $event->id,
            'token_number' => 'TKN-099',
            'token_scope' => 'event',
            'token_date' => today(),
            'sequence_number' => 99,
            'status' => Token::STATUS_ACTIVE,
            'issued_at' => now(),
            'printed_count' => 0,
        ]);

        /** @var ThermalPrinterService $printerService */
        $printerService = app(ThermalPrinterService::class);
        $escPos = $printerService->buildEscPosTokenReceipt($order, $token, false);

        $this->assertMatchesRegularExpression('/Cold Brew\s+x1\s+180\.00/', $escPos);
        $this->assertMatchesRegularExpression('/Butter Croissant\s+x2\s+200\.00/', $escPos);
        $this->assertMatchesRegularExpression('/Total Items:\s+3/', $escPos);
        $this->assertMatchesRegularExpression('/Subtotal:\s+380\.00/', $escPos);
        $this->assertMatchesRegularExpression('/GST: 40%\s+19\.00/', $escPos);
        $this->assertMatchesRegularExpression('/Total Paid:\s+INR 399\.00/', $escPos);
        $this->assertStringNotContainsString('Discount:', $escPos);

        $htmlRes = $this->actingAs($admin)->get(route('admin.tokens.receipt', $token));
        $htmlRes->assertOk();
        $html = (string) $htmlRes->getContent();
        $this->assertStringContainsString('<td class="price-col">180.00</td>', $html);
        $this->assertStringContainsString('<td class="price-col">200.00</td>', $html);
        $this->assertStringContainsString('<td class="right">380.00</td>', $html);
        $this->assertStringContainsString('<td class="right">19.00</td>', $html);
        $this->assertStringContainsString('399.00', $html);
        $this->assertStringNotContainsString('Discount:', $html);

        $this->actingAs($admin)->getJson(route('admin.tokens.show', $token))
            ->assertOk()
            ->assertJsonPath('order.total_products', 3)
            ->assertJsonPath('order.subtotal', '380.00')
            ->assertJsonPath('order.gst_amount', '19.00')
            ->assertJsonPath('order.total_amount', '399.00')
            ->assertJsonPath('order.items.0.line_subtotal', '180.00')
            ->assertJsonPath('order.items.1.line_subtotal', '200.00');
    }

    public function test_admin_sidebar_shows_shop_logo_instead_of_qr_icon(): void
    {
        $admin = User::create([
            'name' => 'Sidebar Admin',
            'email' => 'sidebar-admin@example.com',
            'password' => bcrypt('Password@123'),
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);

        // Fallback built-in badge logo when no custom shop_logo is uploaded
        $defaultRes = $this->actingAs($admin)->get(route('admin.dashboard'));
        $defaultRes->assertOk();
        $defaultHtml = (string) $defaultRes->getContent();
        $this->assertStringContainsString('class="sidebar-brand-logo"', $defaultHtml);
        $this->assertStringContainsString('Crocodile%20Mascot%20Badge%20Logo.png', $defaultHtml);
        $this->assertStringNotContainsString('bi-qr-code-scan', $defaultHtml);

        // Custom uploaded shop_logo from Settings takes precedence
        app(\App\Services\SettingService::class)->set('shop_logo', 'shop/custom-brand.png', 'shop');

        $customRes = $this->actingAs($admin)->get(route('admin.dashboard'));
        $customRes->assertOk();
        $customHtml = (string) $customRes->getContent();
        $this->assertStringContainsString('class="sidebar-brand-logo"', $customHtml);
        $this->assertStringContainsString('/media/shop/custom-brand.png', $customHtml);
        $this->assertStringNotContainsString('bi-qr-code-scan', $customHtml);
    }
}
