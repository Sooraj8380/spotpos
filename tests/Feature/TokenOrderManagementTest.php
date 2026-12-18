<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Token;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TokenOrderManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_stall_handler_sees_only_assigned_stall_tokens_on_order_management_page(): void
    {
        $stallA = $this->createEvent('EVT-STALLA', 'Stall Alpha', 'ALP');
        $stallB = $this->createEvent('EVT-STALLB', 'Stall Beta', 'BET');

        $handler = $this->createStallHandler('handler@example.com');
        $handler->events()->attach($stallA->id, ['is_active' => true, 'assigned_at' => now()]);

        $tokenA = $this->createTokenWithOrder($stallA, 'ALP-001', 'Alice', '9876500001', [
            ['name' => 'Filter Coffee', 'qty' => 2],
            ['name' => 'Veg Puff', 'qty' => 1],
        ]);
        $tokenB = $this->createTokenWithOrder($stallB, 'BET-001', 'Bob', '9876500002', [
            ['name' => 'Masala Chai', 'qty' => 1],
        ]);

        $response = $this->actingAs($handler)->get(route('admin.tokens.order-management'));

        $response->assertOk();
        $response->assertSee('ALP-001', false);
        $response->assertSee('Alice', false);
        $response->assertSee('Filter Coffee', false);
        $response->assertSee('token-tab-btn token-tab-pending active', false);
        $response->assertSee('id="boardStatusInput" value="pending"', false);
        $response->assertSeeInOrder(['Pending (', 'Hold (', 'Cancelled (', 'Delivered (', 'All Orders ('], false);
        $response->assertDontSee('BET-001', false);
        $response->assertDontSee('Bob', false);

        $feedResponse = $this->actingAs($handler)->getJson(route('admin.tokens.order-management.feed'));
        $feedResponse->assertOk()
            ->assertJsonPath('counts.all', 1)
            ->assertJsonPath('counts.pending', 1)
            ->assertJsonPath('counts.hold', 0)
            ->assertJsonPath('counts.cancelled', 0)
            ->assertJsonPath('counts.delivered', 0)
            ->assertJsonPath('tokens.0.token_number', 'ALP-001')
            ->assertJsonPath('tokens.0.customer_name', 'Alice')
            ->assertJsonPath('tokens.0.customer_mobile', '9876500001')
            ->assertJsonCount(2, 'tokens.0.items');
    }

    public function test_stall_handler_can_toggle_token_delivery_status_and_cannot_modify_other_stall(): void
    {
        $stallA = $this->createEvent('EVT-STALLA', 'Stall Alpha', 'ALP');
        $stallB = $this->createEvent('EVT-STALLB', 'Stall Beta', 'BET');

        $handler = $this->createStallHandler('stall.staff@example.com');
        $handler->events()->attach($stallA->id, ['is_active' => true, 'assigned_at' => now()]);

        $tokenA = $this->createTokenWithOrder($stallA, 'ALP-002', 'Charan', '9876500003', [
            ['name' => 'Cold Brew', 'qty' => 3],
        ]);
        $tokenB = $this->createTokenWithOrder($stallB, 'BET-002', 'Deepa', '9876500004', [
            ['name' => 'Lemon Tea', 'qty' => 1],
        ]);

        // Mark as Delivered
        $deliverResponse = $this->actingAs($handler)->patchJson(
            route('admin.tokens.delivery-status', $tokenA),
            ['delivery_status' => 'delivered']
        );

        $deliverResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('token.delivery_status', 'delivered')
            ->assertJsonPath('token.delivery_status_label', 'Delivered');

        $tokenA->refresh();
        $tokenA->order->refresh();
        $this->assertSame(Token::STATUS_COMPLETED, $tokenA->status);
        $this->assertSame(Order::STATUS_COMPLETED, $tokenA->order->order_status);
        $this->assertNotNull($tokenA->order->completed_at);

        // Revert back to Pending
        $pendingResponse = $this->actingAs($handler)->patchJson(
            route('admin.tokens.delivery-status', $tokenA),
            ['delivery_status' => 'pending']
        );

        $pendingResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('token.delivery_status', 'pending')
            ->assertJsonPath('token.delivery_status_label', 'Pending');

        $tokenA->refresh();
        $tokenA->order->refresh();
        $this->assertSame(Token::STATUS_ACTIVE, $tokenA->status);
        $this->assertSame(Order::STATUS_ORDER_RECEIVED, $tokenA->order->order_status);
        $this->assertNull($tokenA->order->completed_at);

        // Cross-stall token update is forbidden
        $forbiddenResponse = $this->actingAs($handler)->patchJson(
            route('admin.tokens.delivery-status', $tokenB),
            ['delivery_status' => 'delivered']
        );
        $forbiddenResponse->assertForbidden();
    }

    public function test_typo_url_redirects_to_order_management(): void
    {
        $handler = $this->createStallHandler('redirect.staff@example.com');

        $this->actingAs($handler)
            ->get('/admin/tokens/order-managemnet')
            ->assertRedirect('/admin/tokens/order-management');
    }

    public function test_super_admin_has_order_management_links_hidden_with_display_none(): void
    {
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super.admin@example.com',
            'password' => 'StrongPass#123',
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);

        $response = $this->actingAs($superAdmin)->get(route('admin.tokens.index'));
        $response->assertOk();
        $response->assertSee('href="' . route('admin.tokens.order-management') . '" class="sidebar-link "  style="display: none;"', false);
        $response->assertSee('title="Open Card Order Management"  style="display: none;"', false);
    }

    public function test_stall_handler_can_hold_resume_and_deliver_token(): void
    {
        $stall = $this->createEvent('EVT-HOLD', 'Hold Stall', 'HLD');
        $handler = $this->createStallHandler('hold.staff@example.com');
        $handler->events()->attach($stall->id, ['is_active' => true, 'assigned_at' => now()]);

        $token = $this->createTokenWithOrder($stall, 'HLD-001', 'Riya', '9876500010', [
            ['name' => 'Cold Coffee', 'qty' => 1],
        ]);

        // Pending -> Hold
        $holdResponse = $this->actingAs($handler)->patchJson(
            route('admin.tokens.delivery-status', $token),
            ['delivery_status' => 'hold']
        );

        $holdResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('token.delivery_status', 'hold')
            ->assertJsonPath('token.delivery_status_label', 'Hold')
            ->assertJsonPath('token.is_hold', true)
            ->assertJsonPath('token.is_delivered', false);

        $token->refresh();
        $token->order->refresh();
        $this->assertSame(Token::STATUS_HOLD, $token->status);
        $this->assertSame(Order::STATUS_ORDER_RECEIVED, $token->order->order_status);

        // Hold -> Pending
        $resumeResponse = $this->actingAs($handler)->patchJson(
            route('admin.tokens.delivery-status', $token),
            ['delivery_status' => 'pending']
        );
        $resumeResponse->assertOk()->assertJsonPath('token.delivery_status', 'pending');

        // Pending -> Hold -> Delivered
        $this->actingAs($handler)->patchJson(
            route('admin.tokens.delivery-status', $token),
            ['delivery_status' => 'hold']
        )->assertOk();

        $deliverFromHoldResponse = $this->actingAs($handler)->patchJson(
            route('admin.tokens.delivery-status', $token),
            ['delivery_status' => 'delivered']
        );

        $deliverFromHoldResponse->assertOk()
            ->assertJsonPath('token.delivery_status', 'delivered')
            ->assertJsonPath('token.is_delivered', true)
            ->assertJsonPath('token.is_hold', false);

        $token->refresh();
        $this->assertSame(Token::STATUS_COMPLETED, $token->status);

        // Delivered cannot jump straight to Hold or Cancelled
        $this->actingAs($handler)->patchJson(
            route('admin.tokens.delivery-status', $token),
            ['delivery_status' => 'hold']
        )->assertStatus(422);

        $this->actingAs($handler)->patchJson(
            route('admin.tokens.delivery-status', $token),
            ['delivery_status' => 'cancelled']
        )->assertStatus(422);
    }

    public function test_stall_handler_can_cancel_token_and_cancelled_tokens_stay_immutable(): void
    {
        $stall = $this->createEvent('EVT-CANC', 'Cancel Stall', 'CNC');
        $handler = $this->createStallHandler('cancel.staff@example.com');
        $handler->events()->attach($stall->id, ['is_active' => true, 'assigned_at' => now()]);

        $pendingToken = $this->createTokenWithOrder($stall, 'CNC-001', 'Karan', '9876500011', [
            ['name' => 'Masala Chai', 'qty' => 2],
        ]);
        $holdToken = $this->createTokenWithOrder($stall, 'CNC-002', 'Neha', '9876500012', [
            ['name' => 'Croissant', 'qty' => 1],
        ]);

        // Pending -> Cancelled
        $cancelResponse = $this->actingAs($handler)->patchJson(
            route('admin.tokens.delivery-status', $pendingToken),
            ['delivery_status' => 'cancelled']
        );

        $cancelResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('token.delivery_status', 'cancelled')
            ->assertJsonPath('token.delivery_status_label', 'Cancelled')
            ->assertJsonPath('token.is_cancelled', true);

        $pendingToken->refresh();
        $pendingToken->order->refresh();
        $this->assertSame(Token::STATUS_CANCELLED, $pendingToken->status);
        $this->assertSame(Order::STATUS_CANCELLED, $pendingToken->order->order_status);

        // Hold -> Cancelled
        $this->actingAs($handler)->patchJson(
            route('admin.tokens.delivery-status', $holdToken),
            ['delivery_status' => 'hold']
        )->assertOk();

        $this->actingAs($handler)->patchJson(
            route('admin.tokens.delivery-status', $holdToken),
            ['delivery_status' => 'cancelled']
        )->assertOk()
            ->assertJsonPath('token.delivery_status', 'cancelled');

        // Feed shows cancelled counts and cards
        $feedResponse = $this->actingAs($handler)->getJson(route('admin.tokens.order-management.feed'));
        $feedResponse->assertOk()
            ->assertJsonPath('counts.pending', 0)
            ->assertJsonPath('counts.hold', 0)
            ->assertJsonPath('counts.cancelled', 2)
            ->assertJsonPath('counts.delivered', 0)
            ->assertJsonPath('counts.all', 2);

        // Cancelled token cannot transition to any other state
        foreach (['pending', 'hold', 'delivered'] as $target) {
            $this->actingAs($handler)->patchJson(
                route('admin.tokens.delivery-status', $pendingToken),
                ['delivery_status' => $target]
            )->assertStatus(422);
        }
    }

    private function createEvent(string $code, string $name, string $prefix): Event
    {
        return Event::create([
            'code' => $code,
            'token_prefix' => $prefix,
            'name' => $name,
            'place' => 'Bengaluru',
            'address' => 'Main Venue',
            'phone_number' => '9876543210',
            'qr_payload' => 'https://localhost/shop?event=' . $code,
            'is_active' => true,
        ]);
    }

    private function createStallHandler(string $email): User
    {
        return User::create([
            'name' => 'Stall Staff',
            'email' => $email,
            'password' => 'StrongPass#123',
            'role' => User::ROLE_STAFF,
            'is_admin' => false,
            'is_active' => true,
        ]);
    }

    /**
     * @param array<int, array{name: string, qty: int}> $items
     */
    private function createTokenWithOrder(Event $event, string $tokenNumber, string $customerName, string $mobile, array $items): Token
    {
        static $seq = 1;
        $seq++;

        $totalQty = collect($items)->sum('qty');
        $order = Order::create([
            'event_id' => $event->id,
            'order_number' => 'ORD-20261217-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
            'token_number' => $tokenNumber,
            'customer_name' => $customerName,
            'customer_mobile' => $mobile,
            'total_products' => $totalQty,
            'subtotal' => 100.00,
            'gst_amount' => 5.00,
            'discount_amount' => 0.00,
            'total_amount' => 105.00,
            'payment_status' => Payment::STATUS_SUCCESS,
            'order_status' => Order::STATUS_ORDER_RECEIVED,
            'ordered_at' => now(),
            'paid_at' => now(),
        ]);

        foreach ($items as $item) {
            $product = Product::create([
                'name' => $item['name'],
                'price' => 50.00,
                'gst_percentage' => 5.00,
                'discount_percentage' => 0.00,
                'is_active' => true,
                'in_stock' => true,
            ]);

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'product_name' => $item['name'],
                'unit_price' => 50.00,
                'gst_percentage' => 5.00,
                'discount_percentage' => 0.00,
                'quantity' => $item['qty'],
                'discount_amount' => 0.00,
                'gst_amount' => 2.50,
                'line_total' => 52.50 * $item['qty'],
            ]);
        }

        return Token::create([
            'order_id' => $order->id,
            'event_id' => $event->id,
            'token_number' => $tokenNumber,
            'token_scope' => 'event:' . $event->id,
            'token_date' => now()->toDateString(),
            'sequence_number' => $seq,
            'status' => Token::STATUS_ACTIVE,
            'issued_at' => now(),
            'printed_count' => 0,
        ]);
    }
}
