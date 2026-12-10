<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentLog;
use App\Models\PrinterJob;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Token;
use App\Models\User;
use App\Services\RazorpayService;
use App\Services\TokenGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class RazorpayPaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    private string $keyId = 'rzp_test_TnkH4IgyF845g8';
    private string $keySecret = 'XqoJtag1a1nNlFX7t8YGaI8F';
    private string $webhookSecret = 'whsec_test_spotpos_123';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.razorpay.mode' => 'test',
            'services.razorpay.key_id' => $this->keyId,
            'services.razorpay.key_secret' => $this->keySecret,
            'services.razorpay.webhook_secret' => $this->webhookSecret,
            'services.razorpay.base_url' => 'https://api.razorpay.com/v1',
        ]);
    }

    public function test_razorpay_credentials_come_strictly_from_env_config_not_db_settings(): void
    {
        Setting::create([
            'key' => 'razorpay_key_id',
            'value' => 'rzp_live_SHOULD_BE_IGNORED',
            'group' => 'razorpay',
            'is_encrypted' => false,
            'is_sensitive' => true,
        ]);

        $service = app(RazorpayService::class);
        $this->assertSame($this->keyId, $service->keyId());
        $this->assertSame($this->keySecret, $service->keySecret());
        $this->assertSame('test', $service->gatewayMode());
    }

    public function test_settings_page_does_not_contain_razorpay_configuration_panel(): void
    {
        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@example.com',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.settings.index'));

        $response->assertOk();
        $response->assertDontSee('Razorpay API Configuration');
        $response->assertDontSee('name="razorpay_key_id"', false);
    }

    public function test_order_cannot_be_created_without_razorpay_configured_no_direct_purchase(): void
    {
        config([
            'services.razorpay.key_id' => '',
            'services.razorpay.key_secret' => '',
        ]);

        $product = Product::create([
            'name' => 'Filter Coffee',
            'price' => 50,
            'stock_status' => Product::STOCK_IN_STOCK,
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/orders', [
            'customer_name' => 'Asha Rao',
            'customer_mobile' => '9876543210',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ]);

        $response->assertStatus(503);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('tokens', 0);
    }

    public function test_token_service_refuses_to_generate_token_for_unpaid_order(): void
    {
        $order = Order::create([
            'order_number' => 'ORD-20261210-0001',
            'customer_name' => 'Unpaid Test',
            'customer_mobile' => '9876543210',
            'total_products' => 1,
            'subtotal' => 100,
            'total_amount' => 100,
            'payment_status' => Payment::STATUS_PENDING,
            'order_status' => Order::STATUS_PAYMENT_PENDING,
        ]);

        $this->expectException(RuntimeException::class);
        app(TokenGenerationService::class)->generateForOrder($order);
    }

    public function test_full_purchase_payment_verification_stores_data_generates_token_and_sends_to_stall_handler(): void
    {
        $event = Event::create([
            'code' => 'EVT-PAY01',
            'name' => 'Tech Summit Stall',
            'place' => 'Hall A',
            'address' => 'Main Campus',
            'phone_number' => '9876543210',
            'qr_payload' => 'https://example.com/shop?event=EVT-PAY01',
            'is_active' => true,
            'printer_mode' => Event::PRINTER_MODE_STALL_BROWSER,
            'printer_name' => 'POS-80C',
            'printer_paper_width' => 80,
            'printer_auto_print' => true,
        ]);

        $product = Product::create([
            'name' => 'Masala Dosa',
            'price' => 100,
            'gst_percentage' => 5,
            'discount_percentage' => 0,
            'stock_status' => Product::STOCK_IN_STOCK,
            'is_active' => true,
        ]);
        $event->products()->attach($product->id, ['stock_status' => Product::STOCK_IN_STOCK]);

        $staff = User::create([
            'name' => 'Stall Handler',
            'email' => 'handler@example.com',
            'password' => 'password123',
            'role' => User::ROLE_STAFF,
            'is_admin' => false,
            'is_active' => true,
        ]);
        $event->users()->attach($staff->id, [
            'is_active' => true,
            'assigned_at' => now(),
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_RzpTest123456',
                'entity' => 'order',
                'amount' => 21000,
                'currency' => 'INR',
                'status' => 'created',
                'created_at' => 1765350000,
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_RzpTest987654' => Http::response([
                'id' => 'pay_RzpTest987654',
                'entity' => 'payment',
                'amount' => 21000,
                'currency' => 'INR',
                'status' => 'captured',
                'order_id' => 'order_RzpTest123456',
                'method' => 'upi',
                'vpa' => 'asha@okicici',
                'email' => 'asha@example.com',
                'contact' => '+919876543210',
                'fee' => 496,
                'tax' => 76,
                'acquirer_data' => [
                    'rrn' => '634512345678',
                    'upi_transaction_id' => 'UPI99887766',
                ],
                'created_at' => 1765350050,
            ], 200),
        ]);

        // 1. Create order (idempotent)
        $idempotencyKey = '11111111-2222-4333-8444-555555555555';
        $createRes = $this->postJson('/api/v1/orders', [
            'event_code' => 'EVT-PAY01',
            'customer_name' => 'Asha Rao',
            'customer_mobile' => '9876543210',
            'idempotency_key' => $idempotencyKey,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ]);
        $createRes->assertCreated();
        $orderNumber = $createRes->json('data.order.order_number');
        $trackingToken = $createRes->json('data.tracking_token');
        $this->assertSame('order_RzpTest123456', $createRes->json('data.razorpay.order_id'));
        $this->assertSame($this->keyId, $createRes->json('data.razorpay.key_id'));

        // Retry with same idempotency_key returns same order without creating duplicates
        $retryRes = $this->postJson('/api/v1/orders', [
            'event_code' => 'EVT-PAY01',
            'customer_name' => 'Asha Rao',
            'customer_mobile' => '9876543210',
            'idempotency_key' => $idempotencyKey,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ]);
        $retryRes->assertOk();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('tokens', 0);

        // Stall handler must NOT see any token before payment succeeds
        $feedBefore = $this->actingAs($staff)->getJson(route('admin.stall.feed', ['event_id' => $event->id]));
        $feedBefore->assertOk()->assertJsonCount(0, 'tokens');

        // 2. Verify payment with valid HMAC signature
        $signature = hash_hmac('sha256', 'order_RzpTest123456|pay_RzpTest987654', $this->keySecret);
        $verifyRes = $this->postJson('/api/v1/payments/razorpay/verify', [
            'razorpay_order_id' => 'order_RzpTest123456',
            'razorpay_payment_id' => 'pay_RzpTest987654',
            'razorpay_signature' => $signature,
            'tracking_token' => $trackingToken,
        ]);

        $verifyRes->assertOk();
        $tokenNumber = $verifyRes->json('data.token.token_number');
        $this->assertNotEmpty($tokenNumber);

        // 3. Assert all structured payment & token data is persisted
        $payment = Payment::query()->firstOrFail();
        $this->assertSame(Payment::STATUS_SUCCESS, $payment->status);
        $this->assertSame('pay_RzpTest987654', $payment->razorpay_payment_id);
        $this->assertSame($tokenNumber, $payment->token_number);
        $this->assertSame('upi', $payment->payment_method);
        $this->assertSame('asha@okicici', $payment->vpa);
        $this->assertSame('634512345678', $payment->acquirer_rrn);
        $this->assertSame('UPI99887766', $payment->acquirer_upi_txn_id);
        $this->assertSame('4.96', (string) $payment->fee_amount);
        $this->assertSame('0.76', (string) $payment->tax_amount);
        $this->assertTrue($payment->captured);
        $this->assertGreaterThanOrEqual(3, PaymentLog::query()->count());

        // 4. Assert token is sent to Stall Handler feed & Print Queue
        $feedAfter = $this->actingAs($staff)->getJson(route('admin.stall.feed', ['event_id' => $event->id]));
        $feedAfter->assertOk()
            ->assertJsonCount(1, 'tokens')
            ->assertJsonPath('tokens.0.token_number', $tokenNumber)
            ->assertJsonPath('tokens.0.razorpay_payment_id', 'pay_RzpTest987654')
            ->assertJsonPath('tokens.0.acquirer_rrn', '634512345678');

        $this->assertDatabaseHas('printer_jobs', [
            'event_id' => $event->id,
            'token_id' => $payment->token_id,
            'status' => PrinterJob::STATUS_PENDING,
        ]);

        // 5. Customer order status endpoint & receipt view fetch stored details
        $statusRes = $this->getJson("/api/v1/orders/{$orderNumber}?token={$trackingToken}");
        $statusRes->assertOk()
            ->assertJsonPath('data.token_number', $tokenNumber)
            ->assertJsonPath('data.latest_payment.razorpay_payment_id', 'pay_RzpTest987654')
            ->assertJsonPath('data.latest_payment.acquirer_rrn', '634512345678');
    }

    public function test_verify_fails_closed_when_signature_invalid_or_gateway_unavailable(): void
    {
        $product = Product::create([
            'name' => 'Idli',
            'price' => 40,
            'stock_status' => Product::STOCK_IN_STOCK,
            'is_active' => true,
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_FailClosed01',
                'amount' => 4000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_FailClosed01' => Http::response(['error' => ['description' => 'Gateway timeout']], 502),
        ]);

        $createRes = $this->postJson('/api/v1/orders', [
            'customer_name' => 'Ravi Kumar',
            'customer_mobile' => '9876543211',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);
        $createRes->assertCreated();
        $trackingToken = $createRes->json('data.tracking_token');

        // Tampered signature rejected
        $badSigRes = $this->postJson('/api/v1/payments/razorpay/verify', [
            'razorpay_order_id' => 'order_FailClosed01',
            'razorpay_payment_id' => 'pay_FailClosed01',
            'razorpay_signature' => 'tampered_signature',
            'tracking_token' => $trackingToken,
        ]);
        $badSigRes->assertStatus(422);

        // Valid signature but gateway API returns 502 -> MUST fail closed (503) & NOT issue token
        $validSig = hash_hmac('sha256', 'order_FailClosed01|pay_FailClosed01', $this->keySecret);
        $downRes = $this->postJson('/api/v1/payments/razorpay/verify', [
            'razorpay_order_id' => 'order_FailClosed01',
            'razorpay_payment_id' => 'pay_FailClosed01',
            'razorpay_signature' => $validSig,
            'tracking_token' => $trackingToken,
        ]);
        $downRes->assertStatus(503)
            ->assertJsonPath('pending_verification', true);

        $this->assertDatabaseCount('tokens', 0);
        $this->assertSame(Payment::STATUS_PENDING, Payment::query()->firstOrFail()->status);
    }

    public function test_webhook_verifies_signature_deduplicates_events_and_processes_refund(): void
    {
        $order = Order::create([
            'order_number' => 'ORD-20261210-0099',
            'customer_name' => 'Webhook User',
            'customer_mobile' => '9876543212',
            'total_products' => 1,
            'subtotal' => 100,
            'total_amount' => 100,
            'payment_status' => Payment::STATUS_PENDING,
            'order_status' => Order::STATUS_PAYMENT_PENDING,
        ]);

        Payment::create([
            'order_id' => $order->id,
            'razorpay_order_id' => 'order_Webhook01',
            'amount' => 100,
            'currency' => 'INR',
            'gateway_mode' => 'test',
            'status' => Payment::STATUS_PENDING,
        ]);

        $capturePayload = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_Webhook01',
                        'order_id' => 'order_Webhook01',
                        'amount' => 10000,
                        'currency' => 'INR',
                        'status' => 'captured',
                        'method' => 'card',
                        'card' => ['network' => 'Visa', 'last4' => '1111', 'type' => 'debit'],
                        'acquirer_data' => ['auth_code' => '123456'],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $sig = hash_hmac('sha256', $capturePayload, $this->webhookSecret);

        $res1 = $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], [
            'HTTP_X-Razorpay-Signature' => $sig,
            'HTTP_X-Razorpay-Event-Id' => 'evt_unique_001',
            'CONTENT_TYPE' => 'application/json',
        ], $capturePayload);
        $res1->assertOk()->assertJsonPath('status', 'ok');

        // Replay with same event ID ignored cleanly
        $res2 = $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], [
            'HTTP_X-Razorpay-Signature' => $sig,
            'HTTP_X-Razorpay-Event-Id' => 'evt_unique_001',
            'CONTENT_TYPE' => 'application/json',
        ], $capturePayload);
        $res2->assertOk()->assertJsonPath('status', 'duplicate_ignored');

        $this->assertDatabaseCount('tokens', 1);
        $payment = Payment::query()->firstOrFail();
        $this->assertSame('Visa', $payment->card_network);
        $this->assertSame('1111', $payment->card_last4);
        $this->assertSame('123456', $payment->acquirer_auth_code);

        // Refund via Admin calls Razorpay /refund API
        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'refund-admin@example.com',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_Webhook01/refund' => Http::response([
                'id' => 'rfnd_Test999',
                'entity' => 'refund',
                'amount' => 10000,
                'payment_id' => 'pay_Webhook01',
                'status' => 'processed',
            ], 200),
        ]);

        $refundRes = $this->actingAs($admin)->post(route('admin.payments.refund', $payment), [
            'refund_amount' => 100,
        ]);
        $refundRes->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');

        $payment->refresh();
        $this->assertSame(Payment::STATUS_REFUNDED, $payment->status);
        $this->assertSame('rfnd_Test999', $payment->refund_id);
        $this->assertSame(Token::STATUS_CANCELLED, $payment->token->status);
    }
}
