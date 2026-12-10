<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\PrinterJob;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Token;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StallAutoPrintQueueTest extends TestCase
{
    use RefreshDatabase;

    private function createStallHandler(string $email, Event $event): User
    {
        $user = User::create([
            'name' => 'Handler ' . $event->code,
            'email' => $email,
            'password' => 'StrongPass@123',
            'role' => User::ROLE_STAFF,
            'is_admin' => false,
            'is_active' => true,
        ]);

        $user->events()->attach($event->id, [
            'is_active' => true,
            'assigned_at' => now(),
        ]);

        return $user;
    }

    private function createEventWithProduct(string $code, string $prefix, int $paperWidth = 80): array
    {
        $product = Product::create([
            'name' => 'Filter Coffee ' . $code,
            'price' => 50.00,
            'gst_percentage' => 5,
            'discount_percentage' => 0,
            'stock_status' => Product::STOCK_IN_STOCK,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $event = Event::create([
            'code' => $code,
            'token_prefix' => $prefix,
            'name' => 'Stall ' . $code,
            'place' => 'City ' . $code,
            'address' => '100 Main St',
            'phone_number' => '9876543210',
            'qr_payload' => route('shop.index', ['event' => $code]),
            'is_active' => true,
            'printer_mode' => Event::PRINTER_MODE_STALL_BROWSER,
            'printer_name' => 'POS-80C ' . $code,
            'printer_paper_width' => $paperWidth,
            'printer_auto_print' => true,
        ]);

        $event->products()->attach($product->id, ['stock_status' => Product::STOCK_IN_STOCK]);

        return [$event, $product];
    }

    public function test_order_queues_stall_scoped_print_job_and_only_respective_stall_pc_claims_and_acks_it(): void
    {
        // Ensure direct order mode (no Razorpay keys in DB or env)
        Setting::query()->whereIn('key', ['razorpay_key_id', 'razorpay_key_secret'])->delete();
        config(['services.razorpay.key_id' => '', 'services.razorpay.key_secret' => '']);

        [$stallA, $productA] = $this->createEventWithProduct('EVT-STALLA1', 'STA', 80);
        [$stallB, $productB] = $this->createEventWithProduct('EVT-STALLB1', 'STB', 58);

        $handlerA = $this->createStallHandler('stalla@example.com', $stallA);
        $handlerB = $this->createStallHandler('stallb@example.com', $stallB);

        // Customer places order at Stall A
        $orderResA = $this->postJson('/api/v1/orders', [
            'event_code' => $stallA->code,
            'customer_name' => 'Alice Customer',
            'customer_mobile' => '9876543210',
            'items' => [
                ['product_id' => $productA->id, 'quantity' => 2],
            ],
        ]);
        $orderResA->assertCreated();
        $tokenAId = $orderResA->json('data.order.token.id');
        $this->assertNotNull($tokenAId);

        // Customer places order at Stall B
        $orderResB = $this->postJson('/api/v1/orders', [
            'event_code' => $stallB->code,
            'customer_name' => 'Bob Customer',
            'customer_mobile' => '9876543211',
            'items' => [
                ['product_id' => $productB->id, 'quantity' => 1],
            ],
        ]);
        $orderResB->assertCreated();

        // Both jobs exist in pending spot_pull status
        $jobA = PrinterJob::query()->where('event_id', $stallA->id)->firstOrFail();
        $jobB = PrinterJob::query()->where('event_id', $stallB->id)->firstOrFail();
        $this->assertSame(PrinterJob::DISPATCH_SPOT_PULL, $jobA->dispatch_mode);
        $this->assertSame(PrinterJob::STATUS_PENDING, $jobA->status);
        $this->assertSame(PrinterJob::STATUS_PENDING, $jobB->status);

        // Stall B's PC polls print queue -> must ONLY claim Stall B's job, never Stall A's
        $queueResB = $this->actingAs($handlerB)->getJson(route('admin.stall.print-queue'));
        $queueResB->assertOk();
        $queueResB->assertJsonCount(1, 'jobs');
        $queueResB->assertJsonPath('jobs.0.id', $jobB->id);
        $queueResB->assertJsonPath('jobs.0.paper_width', 58);

        $this->assertSame(PrinterJob::STATUS_PENDING, $jobA->fresh()->status);
        $this->assertSame(PrinterJob::STATUS_PRINTING, $jobB->fresh()->status);

        // Stall A's PC polls print queue -> claims Stall A's job
        $queueResA = $this->actingAs($handlerA)->getJson(route('admin.stall.print-queue'));
        $queueResA->assertOk();
        $queueResA->assertJsonCount(1, 'jobs');
        $queueResA->assertJsonPath('jobs.0.id', $jobA->id);
        $queueResA->assertJsonPath('jobs.0.paper_width', 80);

        // Polling again immediately returns empty (already claimed)
        $this->actingAs($handlerA)
            ->getJson(route('admin.stall.print-queue'))
            ->assertOk()
            ->assertJsonCount(0, 'jobs');

        // Stall A cannot ack Stall B's job
        $this->actingAs($handlerA)
            ->postJson(route('admin.stall.print-jobs.ack', $jobB), ['status' => 'success'])
            ->assertForbidden();

        // Stall A acks its own job -> marks success and increments token printed_count
        $this->actingAs($handlerA)
            ->postJson(route('admin.stall.print-jobs.ack', $jobA), ['status' => 'success'])
            ->assertOk()
            ->assertJsonPath('job.status', PrinterJob::STATUS_SUCCESS);

        $this->assertSame(PrinterJob::STATUS_SUCCESS, $jobA->fresh()->status);
        $this->assertNotNull($jobA->fresh()->printed_at);
        $this->assertSame(1, Token::query()->findOrFail($tokenAId)->printed_count);
    }

    public function test_stale_printing_job_is_reclaimed_and_failed_job_can_be_retried(): void
    {
        Setting::query()->whereIn('key', ['razorpay_key_id', 'razorpay_key_secret'])->delete();
        config(['services.razorpay.key_id' => '', 'services.razorpay.key_secret' => '']);

        [$stall, $product] = $this->createEventWithProduct('EVT-RECLAIM', 'RCL', 80);
        $handler = $this->createStallHandler('reclaim@example.com', $stall);

        $this->postJson('/api/v1/orders', [
            'event_code' => $stall->code,
            'customer_name' => 'Charlie',
            'customer_mobile' => '9876543212',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertCreated();

        $job = PrinterJob::query()->where('event_id', $stall->id)->firstOrFail();

        // First claim
        $this->actingAs($handler)->getJson(route('admin.stall.print-queue'))
            ->assertOk()
            ->assertJsonCount(1, 'jobs');

        // Simulate browser tab closing before ack (stale > 45s)
        $job->forceFill(['claimed_at' => now()->subSeconds(60)])->save();

        // Second poll reclaims the stale job and increments attempts
        $this->actingAs($handler)->getJson(route('admin.stall.print-queue'))
            ->assertOk()
            ->assertJsonCount(1, 'jobs')
            ->assertJsonPath('jobs.0.attempts', 2);

        // Mark failed then retry
        $this->actingAs($handler)
            ->postJson(route('admin.stall.print-jobs.ack', $job), [
                'status' => 'failed',
                'error_message' => 'Printer offline',
            ])
            ->assertOk();
        $this->assertSame(PrinterJob::STATUS_FAILED, $job->fresh()->status);

        $this->actingAs($handler)
            ->postJson(route('admin.stall.print-jobs.retry', $job))
            ->assertOk()
            ->assertJsonPath('status', 'queued');
        $this->assertSame(PrinterJob::STATUS_PENDING, $job->fresh()->status);

        // Next poll picks up retried job
        $this->actingAs($handler)->getJson(route('admin.stall.print-queue'))
            ->assertOk()
            ->assertJsonCount(1, 'jobs');
    }

    public function test_token_receipt_renders_thermal_alignment_css_and_stall_handler_gets_autoprint_bootstrap(): void
    {
        Setting::query()->whereIn('key', ['razorpay_key_id', 'razorpay_key_secret'])->delete();
        config(['services.razorpay.key_id' => '', 'services.razorpay.key_secret' => '']);

        [$stall80, $product80] = $this->createEventWithProduct('EVT-ALIGN80', 'A80', 80);
        [$stall58, $product58] = $this->createEventWithProduct('EVT-ALIGN58', 'A58', 58);

        $handler80 = $this->createStallHandler('align80@example.com', $stall80);
        $handler58 = $this->createStallHandler('align58@example.com', $stall58);

        $res80 = $this->postJson('/api/v1/orders', [
            'event_code' => $stall80->code,
            'customer_name' => 'Thermal Tester',
            'customer_mobile' => '9876543213',
            'items' => [['product_id' => $product80->id, 'quantity' => 3]],
        ])->assertCreated();

        $res58 = $this->postJson('/api/v1/orders', [
            'event_code' => $stall58->code,
            'customer_name' => 'Small Roll Tester',
            'customer_mobile' => '9876543214',
            'items' => [['product_id' => $product58->id, 'quantity' => 1]],
        ])->assertCreated();

        $token80Id = $res80->json('data.order.token.id');
        $token58Id = $res58->json('data.order.token.id');

        $receipt80 = $this->actingAs($handler80)->get(route('admin.tokens.receipt', $token80Id));
        $receipt80->assertOk();
        $receipt80->assertSee('size: 80mm auto;', false);
        $receipt80->assertSee('width: 72mm;', false);
        $receipt80->assertSee('padding: 3mm 2mm 11mm;', false);
        $receipt80->assertSee('A80-001');
        $receipt80->assertSee('Filter Coffee EVT-ALIGN80');
        $receipt80->assertSee('x3');
        $receipt80->assertSee('Thank you for your order!');

        $receipt58 = $this->actingAs($handler58)->get(route('admin.tokens.receipt', $token58Id));
        $receipt58->assertOk();
        $receipt58->assertSee('size: 58mm auto;', false);
        $receipt58->assertSee('width: 48mm;', false);
        $receipt58->assertSee('padding: 2.5mm 1.5mm 9mm;', false);
        $receipt58->assertSee('A58-001');
        $receipt58->assertSee('Thank you for your order!');

        // Token preview modal JSON provides printing-style metadata
        $show80 = $this->actingAs($handler80)->getJson(route('admin.tokens.show', $token80Id));
        $show80->assertOk();
        $show80->assertJsonPath('token_number', 'A80-001');
        $show80->assertJsonPath('paper_width', 80);
        $show80->assertJsonPath('order.total_products', 3);
        $show80->assertJsonPath('receipt_url', route('admin.tokens.receipt', $token80Id));

        // Stall handler gets auto-print bootstrap on admin pages (e.g. Orders & Spot Counter)
        $ordersPage = $this->actingAs($handler80)->get(route('admin.orders.index'));
        $ordersPage->assertOk();
        $ordersPage->assertSee('spotposAutoPrintBootstrap', false);
        $ordersPage->assertSee($stall80->code, false);

        $counterPage = $this->actingAs($handler80)->get(route('admin.stall.counter'));
        $counterPage->assertOk();
        $counterPage->assertSee('counterAutoPrintToggle', false);
        $counterPage->assertSee('liveTokensBody', false);
        $counterPage->assertSee('printJobsBody', false);
    }

    public function test_event_form_persists_printer_configuration_and_token_prefix(): void
    {
        Storage::fake('public');
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'adminprint@example.com',
            'password' => 'StrongPass@123',
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.events.store'), [
            'name' => 'Printer Config Stall',
            'place' => 'Trivandrum',
            'address' => 'Technopark Phase 1',
            'phone_number' => '9876543219',
            'token_prefix' => 'tvm',
            'printer_mode' => Event::PRINTER_MODE_STALL_BROWSER,
            'printer_name' => 'POS-80C USB',
            'printer_paper_width' => '58',
            'printer_auto_print' => '1',
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('admin.events.index'));

        $event = Event::query()->where('name', 'Printer Config Stall')->firstOrFail();
        $this->assertSame('TVM', $event->token_prefix);
        $this->assertSame(Event::PRINTER_MODE_STALL_BROWSER, $event->printer_mode);
        $this->assertSame('POS-80C USB', $event->printer_name);
        $this->assertSame(58, $event->printer_paper_width);
        $this->assertTrue($event->printer_auto_print);
    }

    public function test_windows_usb_direct_print_triggers_automatically_on_order_without_browser(): void
    {
        Setting::query()->whereIn('key', ['razorpay_key_id', 'razorpay_key_secret'])->delete();
        config(['services.razorpay.key_id' => '', 'services.razorpay.key_secret' => '']);

        $captured = [];
        config([
            'services.thermal_printer.windows_fake' => function (string $payload, string $printerName, string $docName) use (&$captured): string {
                $captured[] = [
                    'payload' => $payload,
                    'printer_name' => $printerName,
                    'doc_name' => $docName,
                ];

                return $printerName !== '' ? $printerName : 'POS-80C';
            },
        ]);

        $product = Product::create([
            'name' => 'Signature Cold Brew Coffee With Extra Caramel Drizzle',
            'price' => 120.00,
            'gst_percentage' => 5,
            'discount_percentage' => 0,
            'stock_status' => Product::STOCK_IN_STOCK,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $event = Event::create([
            'code' => 'EVT-DIRECT1',
            'token_prefix' => 'DIR',
            'name' => 'Direct Print Stall',
            'place' => 'Bengaluru',
            'address' => 'MG Road',
            'phone_number' => '9876543210',
            'qr_payload' => route('shop.index', ['event' => 'EVT-DIRECT1']),
            'is_active' => true,
            'printer_mode' => Event::PRINTER_MODE_WINDOWS_USB,
            'printer_name' => null, // Resolves to Windows default printer (POS-80C)
            'printer_paper_width' => 80,
            'printer_auto_print' => true,
        ]);
        $event->products()->attach($product->id, ['stock_status' => Product::STOCK_IN_STOCK]);

        $orderRes = $this->postJson('/api/v1/orders', [
            'event_code' => $event->code,
            'customer_name' => 'Direct Buyer',
            'customer_mobile' => '9876543215',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ]);
        $orderRes->assertCreated();

        $this->assertCount(1, $captured);
        $payload = $captured[0]['payload'];
        $this->assertStringContainsString('ORDER TOKEN', $payload);
        $this->assertStringContainsString('DIR-001', $payload);
        $this->assertStringContainsString(str_repeat('-', 48), $payload);
        $this->assertStringContainsString('ITEM', $payload);
        $this->assertStringContainsString('QTY', $payload);
        $this->assertStringContainsString('x2', $payload);
        $this->assertStringContainsString('INR 252.00', $payload);
        $this->assertStringContainsString('Please collect your order at counter.', $payload);
        $this->assertStringContainsString('Thank you for your order!', $payload);
        $this->assertStringContainsString("\n\n\n\n\n\n\n\x1DV\x01", $payload);

        $job = PrinterJob::query()->where('event_id', $event->id)->firstOrFail();
        $this->assertSame(PrinterJob::DISPATCH_SERVER, $job->dispatch_mode);
        $this->assertSame(PrinterJob::STATUS_SUCCESS, $job->status);
        $this->assertSame('usb', $job->printer_connection);
        $this->assertSame('POS-80C', $job->printer_name);

        $tokenId = $orderRes->json('data.order.token.id');
        $this->assertSame(1, Token::query()->findOrFail($tokenId)->printed_count);
    }

    public function test_headless_stall_print_agent_api_claims_and_acknowledges_escpos_jobs(): void
    {
        Setting::query()->whereIn('key', ['razorpay_key_id', 'razorpay_key_secret'])->delete();
        config(['services.razorpay.key_id' => '', 'services.razorpay.key_secret' => '']);
        Setting::query()->updateOrCreate(
            ['key' => 'stall_print_agent_secret'],
            ['value' => 'test-agent-secret-123', 'group' => 'printer', 'is_encrypted' => false]
        );

        [$stall, $product] = $this->createEventWithProduct('EVT-AGENT1', 'AGT', 80);

        $orderRes = $this->postJson('/api/v1/orders', [
            'event_code' => $stall->code,
            'customer_name' => 'Agent Customer',
            'customer_mobile' => '9876543216',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertCreated();

        // Unauthorized request rejected
        $this->getJson('/api/v1/stall-print/queue?event=' . $stall->code)->assertForbidden();

        // Authorized agent polls and receives base64 ESC/POS payload
        $queueRes = $this->withHeaders(['X-Stall-Print-Key' => 'test-agent-secret-123'])
            ->getJson('/api/v1/stall-print/queue?event=' . $stall->code);
        $queueRes->assertOk();
        $queueRes->assertJsonCount(1, 'jobs');

        $jobId = $queueRes->json('jobs.0.id');
        $decodedPayload = base64_decode((string) $queueRes->json('jobs.0.payload_base64'), true);
        $this->assertNotFalse($decodedPayload);
        $this->assertStringContainsString('AGT-001', $decodedPayload);

        // Agent acks success
        $this->withHeaders(['X-Stall-Print-Key' => 'test-agent-secret-123'])
            ->postJson("/api/v1/stall-print/jobs/{$jobId}/ack", [
                'status' => 'success',
                'printer_name' => 'POS-80C',
            ])
            ->assertOk()
            ->assertJsonPath('job.status', PrinterJob::STATUS_SUCCESS);

        $tokenId = $orderRes->json('data.order.token.id');
        $this->assertSame(1, Token::query()->findOrFail($tokenId)->printed_count);
    }

    public function test_windows_usb_mode_routes_to_stall_pull_queue_when_server_is_not_windows(): void
    {
        Setting::query()->whereIn('key', ['razorpay_key_id', 'razorpay_key_secret'])->delete();
        config([
            'services.razorpay.key_id' => '',
            'services.razorpay.key_secret' => '',
            'services.thermal_printer.windows_fake' => null,
            'services.thermal_printer.direct_windows_supported' => false,
        ]);

        $product = Product::create([
            'name' => 'Masala Chai',
            'price' => 40.00,
            'gst_percentage' => 0,
            'discount_percentage' => 0,
            'stock_status' => Product::STOCK_IN_STOCK,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $event = Event::create([
            'code' => 'EVT-LINUX1',
            'token_prefix' => 'LNX',
            'name' => 'Linux Hosted Event',
            'place' => 'Chennai',
            'address' => 'OMR',
            'phone_number' => '9876543210',
            'qr_payload' => route('shop.index', ['event' => 'EVT-LINUX1']),
            'is_active' => true,
            'printer_mode' => Event::PRINTER_MODE_WINDOWS_USB,
            'printer_name' => 'POS-80C',
            'printer_paper_width' => 80,
            'printer_auto_print' => true,
        ]);
        $event->products()->attach($product->id, ['stock_status' => Product::STOCK_IN_STOCK]);

        $handler = $this->createStallHandler('linuxhandler@example.com', $event);

        $orderRes = $this->postJson('/api/v1/orders', [
            'event_code' => $event->code,
            'customer_name' => 'QR Buyer',
            'customer_mobile' => '9876543218',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);
        $orderRes->assertCreated();

        $job = PrinterJob::query()->where('event_id', $event->id)->firstOrFail();
        $this->assertSame(PrinterJob::DISPATCH_SPOT_PULL, $job->dispatch_mode);
        $this->assertSame(PrinterJob::STATUS_PENDING, $job->status);
        $this->assertNull($job->error_message);
        $this->assertStringContainsString('LNX-001', (string) $job->payload);

        // Manual print action on a Linux host queues cleanly instead of failing with a Windows-host error
        $tokenId = $orderRes->json('data.order.token.id');
        $this->actingAs($handler)
            ->postJson(route('admin.tokens.print', $tokenId))
            ->assertOk()
            ->assertJsonPath('status', PrinterJob::STATUS_PENDING);

        // Stall counter keeps browser print popup disabled so the headless USB agent claims the raw ESC/POS jobs
        $counterPage = $this->actingAs($handler)->get(route('admin.stall.counter'));
        $counterPage->assertOk();
        $counterPage->assertDontSee('Browser Pull Active', false);
        $counterPage->assertSee('Headless USB Agent Queue (No Popup)', false);
        $counterPage->assertSee('"auto_print":false', false);

        // Headless Windows print agent pulls and acknowledges the queued raw ESC/POS jobs
        $agentKey = app(\App\Services\SettingService::class)->ensureStallPrintAgentKey();
        $queueRes = $this->withHeaders(['X-Stall-Print-Key' => $agentKey])
            ->getJson('/api/v1/stall-print/queue?event=' . $event->code);
        $queueRes->assertOk();
        $queueRes->assertJsonCount(2, 'jobs');
        $decoded = base64_decode((string) $queueRes->json('jobs.0.payload_base64'), true);
        $this->assertNotFalse($decoded);
        $this->assertStringContainsString('LNX-001', $decoded);

        $firstJobId = $queueRes->json('jobs.0.id');
        $this->withHeaders(['X-Stall-Print-Key' => $agentKey])
            ->postJson("/api/v1/stall-print/jobs/{$firstJobId}/ack", [
                'status' => 'success',
                'printer_name' => 'POS-80C',
            ])
            ->assertOk()
            ->assertJsonPath('job.status', PrinterJob::STATUS_SUCCESS);
    }

    public function test_event_form_defaults_to_windows_usb_even_when_server_is_not_windows(): void
    {
        config([
            'services.thermal_printer.windows_fake' => null,
            'services.thermal_printer.direct_windows_supported' => false,
        ]);

        Storage::fake('public');
        $admin = User::create([
            'name' => 'Admin NonWindows',
            'email' => 'adminlinux@example.com',
            'password' => 'StrongPass@123',
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);

        $this->actingAs($admin)->post(route('admin.events.store'), [
            'name' => 'Default Linux Mode Event',
            'place' => 'Pune',
            'address' => 'Hinjewadi',
            'phone_number' => '9876543211',
            'is_active' => '1',
        ])->assertRedirect(route('admin.events.index'));

        $event = Event::query()->where('name', 'Default Linux Mode Event')->firstOrFail();
        $this->assertSame(Event::PRINTER_MODE_WINDOWS_USB, $event->printer_mode);
    }
}
