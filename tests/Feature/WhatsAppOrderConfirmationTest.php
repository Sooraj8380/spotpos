<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use App\Services\Msg91WhatsAppService;
use App\Services\RazorpayService;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppOrderConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_normalization_handles_local_and_international_numbers(): void
    {
        config(['services.msg91.default_country_code' => '91']);

        /** @var Msg91WhatsAppService $service */
        $service = app(Msg91WhatsAppService::class);

        $this->assertSame('919876543210', $service->formatPhoneNumber('9876543210'));
        $this->assertSame('919876543210', $service->formatPhoneNumber('09876543210'));
        $this->assertSame('919876543210', $service->formatPhoneNumber('+91 98765-43210'));
        $this->assertSame('919876543210', $service->formatPhoneNumber('919876543210'));
        $this->assertNull($service->formatPhoneNumber('12345'));
    }

    public function test_verified_payment_dispatches_msg91_whatsapp_template_once(): void
    {
        $this->configureMsg91();

        Http::fake([
            'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/' => Http::response([
                'status' => 'success',
                'request_id' => 'msg91-req-12345',
            ], 200),
        ]);

        [$order, $payment] = $this->createPendingOrderWithPayment();

        /** @var RazorpayService $razorpay */
        $razorpay = app(RazorpayService::class);

        $gatewayPayload = $this->capturedGatewayDetails($payment, $order);

        $razorpay->processVerifiedPayment(
            $payment->razorpay_order_id,
            'pay_test_001',
            'sig_test_001',
            $gatewayPayload
        );

        // Second call must hit idempotency guard and never send a duplicate WhatsApp message.
        $razorpay->processVerifiedPayment(
            $payment->razorpay_order_id,
            'pay_test_001',
            'sig_test_001',
            $gatewayPayload
        );

        Http::assertSentCount(1);
        Http::assertSent(function (ClientRequest $request): bool {
            $body = $request->data();
            $entry = $body['payload']['template']['to_and_components'][0] ?? [];

            return $request->url() === 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/'
                && $request->header('authkey') === ['test-msg91-authkey']
                && ($body['integrated_number'] ?? null) === '917736940405'
                && ($body['content_type'] ?? null) === 'template'
                && ($body['payload']['template']['name'] ?? null) === 'event_order_confirmation'
                && ($body['payload']['template']['language']['code'] ?? null) === 'en'
                && ($body['payload']['template']['language']['policy'] ?? null) === 'deterministic'
                && array_key_exists('namespace', $body['payload']['template'])
                && $body['payload']['template']['namespace'] === null
                && ($entry['to'] ?? []) === ['919876543210']
                && ($entry['components']['body_1']['value'] ?? null) === 'TF-001'
                && ($entry['components']['body_2']['value'] ?? null) === '18 Dec 2026, 12:15 PM'
                && ($entry['components']['body_3']['value'] ?? null) === 'Tech Fest Stall'
                && ($entry['components']['body_4']['value'] ?? null) === 'Cold Coffee'
                && ($entry['components']['body_5']['value'] ?? null) === '2'
                && ($entry['components']['body_6']['value'] ?? null) === '₹210.00';
        });

        $order->refresh();
        $this->assertSame(Order::WHATSAPP_STATUS_SENT, $order->whatsapp_status);
        $this->assertSame('msg91-req-12345', $order->whatsapp_request_id);
        $this->assertNotNull($order->whatsapp_sent_at);
        $this->assertNull($order->whatsapp_error);
    }

    public function test_msg91_failure_does_not_block_payment_verification_or_token_generation(): void
    {
        $this->configureMsg91();

        Http::fake([
            'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/' => Http::response([
                'status' => 'fail',
                'hasError' => true,
                'message' => 'Invalid template parameter',
            ], 422),
        ]);

        [$order, $payment] = $this->createPendingOrderWithPayment();

        /** @var RazorpayService $razorpay */
        $razorpay = app(RazorpayService::class);

        $verified = $razorpay->processVerifiedPayment(
            $payment->razorpay_order_id,
            'pay_test_002',
            'sig_test_002',
            $this->capturedGatewayDetails($payment, $order, 'pay_test_002')
        );

        $order->refresh();

        $this->assertSame(Payment::STATUS_SUCCESS, $verified->status);
        $this->assertSame(Payment::STATUS_SUCCESS, $order->payment_status);
        $this->assertSame('TF-001', $order->token_number);
        $this->assertSame(Order::WHATSAPP_STATUS_FAILED, $order->whatsapp_status);
        $this->assertNull($order->whatsapp_sent_at);
        $this->assertStringContainsString('Invalid template parameter', (string) $order->whatsapp_error);
    }

    public function test_non_event_order_respects_send_for_non_event_config(): void
    {
        $this->configureMsg91(['send_for_non_event' => false]);

        Http::fake();

        [$order, $payment] = $this->createPendingOrderWithPayment(withEvent: false);

        /** @var RazorpayService $razorpay */
        $razorpay = app(RazorpayService::class);
        $razorpay->processVerifiedPayment(
            $payment->razorpay_order_id,
            'pay_test_003',
            'sig_test_003',
            $this->capturedGatewayDetails($payment, $order, 'pay_test_003')
        );

        Http::assertNothingSent();
        $this->assertNull($order->fresh()->whatsapp_status);
    }

    public function test_super_admin_can_resend_whatsapp_for_paid_order(): void
    {
        $this->configureMsg91();

        Http::fake([
            'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/' => Http::response([
                'status' => 'success',
                'request_id' => 'msg91-resend-01',
            ], 200),
        ]);

        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);

        [$order, $payment] = $this->createPendingOrderWithPayment();
        $order->update([
            'payment_status' => Payment::STATUS_SUCCESS,
            'order_status' => Order::STATUS_ORDER_RECEIVED,
            'token_number' => 'TF-001',
            'paid_at' => now(),
            'whatsapp_status' => Order::WHATSAPP_STATUS_FAILED,
            'whatsapp_error' => 'Temporary failure',
        ]);
        $payment->update(['status' => Payment::STATUS_SUCCESS]);

        $response = $this->actingAs($admin)->post(route('admin.orders.resend-whatsapp', $order));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(Order::WHATSAPP_STATUS_SENT, $order->whatsapp_status);
        $this->assertSame('msg91-resend-01', $order->whatsapp_request_id);
        $this->assertNull($order->whatsapp_error);
    }

    public function test_admin_settings_encrypts_msg91_auth_key_and_preserves_when_blank(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);

        $saveRes = $this->actingAs($admin)->put(route('admin.settings.update'), [
            'shop_name' => 'SpotPOS Cafe',
            'currency_symbol' => '₹',
            'printer_driver' => 'log',
            'printer_name' => 'POS-80C',
            'printer_port' => 9100,
            'printer_paper_width' => 80,
            'msg91_enabled' => '1',
            'msg91_send_for_non_event' => '1',
            'msg91_auth_key' => 'secret-msg91-key-9876',
            'msg91_integrated_number' => '917736940405',
            'msg91_template_name' => 'event_order_confirmation',
            'msg91_template_language' => 'en',
            'msg91_default_country_code' => '91',
            'msg91_body_1' => 'token_number',
            'msg91_body_2' => 'ordered_at',
            'msg91_body_3' => 'event_name',
            'msg91_body_4' => 'items_names',
            'msg91_body_5' => 'total_products',
            'msg91_body_6' => 'total_amount',
        ]);
        $saveRes->assertRedirect();

        /** @var SettingService $settings */
        $settings = app(SettingService::class);
        $this->assertSame('secret-msg91-key-9876', $settings->get('msg91_auth_key'));
        $rawStored = \App\Models\Setting::query()->where('key', 'msg91_auth_key')->firstOrFail();
        $this->assertTrue((bool) $rawStored->is_encrypted);
        $this->assertTrue((bool) $rawStored->is_sensitive);
        $this->assertNotSame('secret-msg91-key-9876', $rawStored->value);

        // Submitting Settings again with blank msg91_auth_key preserves existing encrypted key.
        $resaveRes = $this->actingAs($admin)->put(route('admin.settings.update'), [
            'shop_name' => 'SpotPOS Cafe',
            'currency_symbol' => '₹',
            'printer_driver' => 'log',
            'printer_name' => 'POS-80C',
            'printer_port' => 9100,
            'printer_paper_width' => 80,
            'msg91_enabled' => '1',
            'msg91_send_for_non_event' => '1',
            'msg91_auth_key' => '',
            'msg91_integrated_number' => '917736940405',
            'msg91_template_name' => 'event_order_confirmation',
            'msg91_template_language' => 'en',
            'msg91_default_country_code' => '91',
        ]);
        $resaveRes->assertRedirect();
        $this->assertSame('secret-msg91-key-9876', $settings->get('msg91_auth_key'));

        $page = $this->actingAs($admin)->get(route('admin.settings.index'));
        $page->assertOk();
        $page->assertSee('9876');
        $page->assertDontSee('secret-msg91-key-9876');
    }

    private function configureMsg91(array $overrides = []): void
    {
        config([
            'services.printer.auto_print' => false,
            'services.msg91' => array_merge([
                'enabled' => true,
                'auth_key' => 'test-msg91-authkey',
                'integrated_number' => '917736940405',
                'template_name' => 'event_order_confirmation',
                'template_language' => 'en',
                'namespace' => null,
                'default_country_code' => '91',
                'endpoint' => 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
                'send_for_non_event' => true,
                'timeout' => 10,
                'body_fields' => [
                    'body_1' => 'token_number',
                    'body_2' => 'ordered_at',
                    'body_3' => 'event_name',
                    'body_4' => 'items_names',
                    'body_5' => 'total_products',
                    'body_6' => 'total_amount',
                ],
            ], $overrides),
        ]);
    }

    /**
     * @return array{0: Order, 1: Payment}
     */
    private function createPendingOrderWithPayment(bool $withEvent = true): array
    {
        $event = null;
        if ($withEvent) {
            $event = Event::create([
                'code' => 'EVT-WA01',
                'token_prefix' => 'TF',
                'name' => 'Tech Fest Stall',
                'place' => 'Bengaluru',
                'address' => 'MG Road',
                'phone_number' => '9876543210',
                'qr_payload' => 'https://localhost/shop?event=EVT-WA01',
                'is_active' => true,
                'printer_mode' => Event::PRINTER_MODE_LOG,
                'printer_auto_print' => false,
            ]);
        }

        $order = Order::create([
            'event_id' => $event?->id,
            'order_number' => 'ORD-20261218-0001',
            'customer_name' => 'Aarav Sharma',
            'customer_mobile' => '9876543210',
            'total_products' => 2,
            'subtotal' => 200.00,
            'gst_amount' => 10.00,
            'discount_amount' => 0.00,
            'total_amount' => 210.00,
            'payment_status' => Payment::STATUS_PENDING,
            'order_status' => Order::STATUS_PAYMENT_PENDING,
            'source' => $event ? 'event_qr' : 'qr_menu',
            'ordered_at' => \Carbon\Carbon::parse('2026-12-18 12:15:00'),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => null,
            'product_name' => 'Cold Coffee',
            'unit_price' => 100.00,
            'gst_percentage' => 5.00,
            'discount_percentage' => 0.00,
            'quantity' => 2,
            'discount_amount' => 0.00,
            'gst_amount' => 10.00,
            'line_total' => 210.00,
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'razorpay_order_id' => 'order_rzp_001',
            'amount' => 210.00,
            'currency' => 'INR',
            'status' => Payment::STATUS_PENDING,
        ]);

        return [$order, $payment];
    }

    /**
     * @return array<string, mixed>
     */
    private function capturedGatewayDetails(Payment $payment, Order $order, string $paymentId = 'pay_test_001'): array
    {
        return [
            'id' => $paymentId,
            'order_id' => $payment->razorpay_order_id,
            'status' => 'captured',
            'currency' => 'INR',
            'amount' => (int) round((float) $order->total_amount * 100),
            'method' => 'upi',
        ];
    }
}
