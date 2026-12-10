<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\SettingService;
use App\Services\WindowsPrintConnectorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class WindowsPrintConnectorTest extends TestCase
{
    use RefreshDatabase;

    public function test_connector_service_builds_self_contained_zip_archive(): void
    {
        $event = Event::create([
            'code' => 'EVT-STALL99',
            'name' => 'Food Court Stall',
            'place' => 'Bengaluru',
            'address' => '123 Expo Road',
            'phone_number' => '9876543210',
            'qr_payload' => 'https://example.com/shop?event=EVT-STALL99',
            'is_active' => true,
            'printer_mode' => Event::PRINTER_MODE_WINDOWS_USB,
            'printer_name' => 'POS-80C',
            'printer_paper_width' => 80,
            'printer_auto_print' => true,
        ]);

        /** @var WindowsPrintConnectorService $service */
        $service = app(WindowsPrintConnectorService::class);
        $package = $service->buildConnectorZip($event, 'https://relaxplzz.com/Crocodile', 'POS-80C');

        $this->assertSame('SpotPOS-Print-Connector-EVT-STALL99.zip', $package['filename']);
        $this->assertNotEmpty($package['content']);

        $tmp = tempnam(sys_get_temp_dir(), 'spotpos_test_');
        $this->assertNotFalse($tmp);

        try {
            file_put_contents($tmp, $package['content']);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($tmp) === true);

            $installBat = $zip->getFromName('Install-and-Start-Printer.bat');
            $uninstallBat = $zip->getFromName('Uninstall-Printer-Agent.bat');
            $zip->close();

            $this->assertIsString($installBat);
            $this->assertIsString($uninstallBat);
            $this->assertStringContainsString('EVT-STALL99', $installBat);
            $this->assertStringContainsString('POS-80C', $installBat);
            $this->assertStringContainsString('FromBase64String', $installBat);
            $this->assertStringContainsString('-EncodedCommand', $uninstallBat);

            preg_match("/FromBase64String\\('([^']+)'\\)/", $installBat, $m);
            $this->assertNotEmpty($m[1] ?? '');
            $setupPs = base64_decode($m[1], true);
            $this->assertIsString($setupPs);

            preg_match_all("/FromBase64String\\('([^']+)'\\)/", $setupPs, $embedded);
            $this->assertCount(4, $embedded[1]);

            $configJson = base64_decode($embedded[1][0], true);
            $config = json_decode((string) $configJson, true);
            $this->assertSame('https://relaxplzz.com/Crocodile', $config['server_url']);
            $this->assertSame('EVT-STALL99', $config['event_code']);
            $this->assertSame('POS-80C', $config['printer_name']);
            $this->assertSame(app(SettingService::class)->ensureStallPrintAgentKey(), $config['agent_key']);
        } finally {
            @unlink((string) $tmp);
        }
    }

    public function test_stall_handler_can_download_connector_and_sees_friendly_offline_guidance(): void
    {
        config(['services.thermal_printer.direct_windows_supported' => false]);

        $event = Event::create([
            'code' => 'EVT-LIVE01',
            'name' => 'Main Counter',
            'place' => 'Expo Hall',
            'address' => '456 Hall B',
            'phone_number' => '9876543211',
            'qr_payload' => 'https://example.com/shop?event=EVT-LIVE01',
            'is_active' => true,
            'printer_mode' => Event::PRINTER_MODE_WINDOWS_USB,
            'printer_name' => 'POS-80C',
            'printer_paper_width' => 80,
            'printer_auto_print' => true,
        ]);

        $staff = User::create([
            'name' => 'Stall Operator',
            'email' => 'stall@example.com',
            'password' => 'password123',
            'role' => User::ROLE_STAFF,
            'is_admin' => false,
            'is_active' => true,
        ]);

        $event->users()->attach($staff->id, [
            'is_active' => true,
            'assigned_at' => now(),
        ]);

        $this->actingAs($staff);

        $counterResponse = $this->get(route('admin.stall.counter'));
        $counterResponse->assertOk();
        $counterResponse->assertSee('Download Print Connector');
        $counterResponse->assertSee('USB Print Connector Offline');

        $logsResponse = $this->get(route('admin.stall.logs'));
        $logsResponse->assertOk();
        $logsResponse->assertSee('Download Print Connector');
        $logsResponse->assertSee('Install-and-Start-Printer.bat');

        $feedResponse = $this->getJson(route('admin.stall.feed', ['event_id' => $event->id]));
        $feedResponse->assertOk();
        $reason = (string) $feedResponse->json('printer_diagnostics.reason');
        $this->assertStringContainsString('Download Print Connector', $reason);
        $this->assertStringNotContainsString('Run scripts\\launch-stall-print-agent.bat', $reason);

        $downloadResponse = $this->get(route('admin.stall.print-agent.download', ['event_id' => $event->id]));
        $downloadResponse->assertOk();
        $downloadResponse->assertHeader('Content-Type', 'application/zip');
    }
}
