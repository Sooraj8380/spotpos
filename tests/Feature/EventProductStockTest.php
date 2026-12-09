<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EventProductStockTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'Super Admin',
            'email' => 'admin@example.com',
            'password' => 'StrongPass@123',
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
            'is_active' => true,
        ]);
    }

    private function createStallHandler(): User
    {
        return User::create([
            'name' => 'Stall Handler',
            'email' => 'stall@example.com',
            'password' => 'StrongPass@123',
            'role' => User::ROLE_STAFF,
            'is_admin' => false,
            'is_active' => true,
        ]);
    }

    private function createProduct(string $name, float $price = 100.00, string $stockStatus = Product::STOCK_IN_STOCK): Product
    {
        return Product::create([
            'name' => $name,
            'price' => $price,
            'gst_percentage' => 5,
            'discount_percentage' => 0,
            'stock_status' => $stockStatus,
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    public function test_add_and_edit_event_render_on_separate_pages_without_modals(): void
    {
        Storage::fake('public');
        $admin = $this->createSuperAdmin();
        $product = $this->createProduct('Masala Chai');

        $event = Event::create([
            'code' => 'EVT-TEST0001',
            'name' => 'Existing Stall',
            'place' => 'City Center',
            'address' => '123 Main Road',
            'phone_number' => '9876543210',
            'qr_payload' => route('shop.index', ['event' => 'EVT-TEST0001']),
            'is_active' => true,
        ]);

        $indexResponse = $this->actingAs($admin)->get(route('admin.events.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee(route('admin.events.create'), false);
        $indexResponse->assertSee(route('admin.events.edit', $event), false);
        $indexResponse->assertDontSee('id="createEventModal"', false);
        $indexResponse->assertDontSee('id="editEventModal"', false);

        $createResponse = $this->actingAs($admin)->get(route('admin.events.create'));
        $createResponse->assertOk();
        $createResponse->assertSee('Add New Event');
        $createResponse->assertSee($product->name);

        $editResponse = $this->actingAs($admin)->get(route('admin.events.edit', $event));
        $editResponse->assertOk();
        $editResponse->assertSee('Edit Event Details');
        $editResponse->assertSee($product->name);
    }

    public function test_creating_event_marks_all_selected_products_as_in_stock(): void
    {
        Storage::fake('public');
        $admin = $this->createSuperAdmin();

        $chai = $this->createProduct('Masala Chai', 30.00, Product::STOCK_OUT_OF_STOCK);
        $samosa = $this->createProduct('Veg Samosa', 40.00, Product::STOCK_IN_STOCK);
        $unselected = $this->createProduct('Cold Coffee', 80.00, Product::STOCK_IN_STOCK);

        $response = $this->actingAs($admin)->post(route('admin.events.store'), [
            'name' => 'Food Fiesta',
            'place' => 'Exhibition Ground',
            'address' => '45 Market Street',
            'phone_number' => '9876543210',
            'details' => 'Main gate stall',
            'is_active' => '1',
            'product_ids' => [$chai->id, $samosa->id],
            // Even if someone posts out_of_stock during initial selection, create marks selected products in_stock.
            'product_stock_statuses' => [
                $chai->id => Product::STOCK_OUT_OF_STOCK,
            ],
        ]);

        $response->assertRedirect(route('admin.events.index'));

        $event = Event::query()->where('name', 'Food Fiesta')->firstOrFail();

        $this->assertDatabaseHas('event_product', [
            'event_id' => $event->id,
            'product_id' => $chai->id,
            'stock_status' => Product::STOCK_IN_STOCK,
        ]);
        $this->assertDatabaseHas('event_product', [
            'event_id' => $event->id,
            'product_id' => $samosa->id,
            'stock_status' => Product::STOCK_IN_STOCK,
        ]);
        $this->assertDatabaseMissing('event_product', [
            'event_id' => $event->id,
            'product_id' => $unselected->id,
        ]);
    }

    public function test_updating_event_preserves_existing_stock_status_and_marks_newly_selected_as_in_stock(): void
    {
        Storage::fake('public');
        $admin = $this->createSuperAdmin();

        $p1 = $this->createProduct('Item One');
        $p2 = $this->createProduct('Item Two');
        $p3 = $this->createProduct('Item Three');

        $event = Event::create([
            'code' => 'EVT-EDIT0001',
            'name' => 'Night Market',
            'place' => 'Pier 1',
            'address' => 'Harbor Road',
            'phone_number' => '9876543211',
            'qr_payload' => route('shop.index', ['event' => 'EVT-EDIT0001']),
            'is_active' => true,
        ]);

        $event->products()->sync([
            $p1->id => ['stock_status' => Product::STOCK_IN_STOCK],
            $p2->id => ['stock_status' => Product::STOCK_IN_STOCK],
        ]);

        // Update: mark p1 out_of_stock, uncheck p2, newly select p3 (must become in_stock)
        $response = $this->actingAs($admin)->put(route('admin.events.update', $event), [
            'name' => 'Night Market',
            'place' => 'Pier 1',
            'address' => 'Harbor Road',
            'phone_number' => '9876543211',
            'is_active' => '1',
            'product_ids' => [$p1->id, $p3->id],
            'product_stock_statuses' => [
                $p1->id => Product::STOCK_OUT_OF_STOCK,
                $p3->id => Product::STOCK_OUT_OF_STOCK,
            ],
        ]);

        $response->assertRedirect(route('admin.events.index'));

        $this->assertDatabaseHas('event_product', [
            'event_id' => $event->id,
            'product_id' => $p1->id,
            'stock_status' => Product::STOCK_OUT_OF_STOCK,
        ]);
        $this->assertDatabaseMissing('event_product', [
            'event_id' => $event->id,
            'product_id' => $p2->id,
        ]);
        $this->assertDatabaseHas('event_product', [
            'event_id' => $event->id,
            'product_id' => $p3->id,
            'stock_status' => Product::STOCK_IN_STOCK,
        ]);
    }

    public function test_event_storefront_shows_only_selected_products_and_blocks_out_of_stock_purchase(): void
    {
        Storage::fake('public');
        $admin = $this->createSuperAdmin();

        $chai = $this->createProduct('Masala Chai', 30.00);
        $burger = $this->createProduct('Cheese Burger', 120.00);
        $pizza = $this->createProduct('Margherita Pizza', 200.00);

        $eventA = Event::create([
            'code' => 'EVT-STALLA01',
            'name' => 'Stall A',
            'place' => 'Zone A',
            'address' => 'Street A',
            'phone_number' => '9876543210',
            'qr_payload' => route('shop.index', ['event' => 'EVT-STALLA01']),
            'is_active' => true,
        ]);
        $eventA->products()->sync([
            $chai->id => ['stock_status' => Product::STOCK_IN_STOCK],
            $burger->id => ['stock_status' => Product::STOCK_OUT_OF_STOCK],
        ]);

        $eventB = Event::create([
            'code' => 'EVT-STALLB02',
            'name' => 'Stall B',
            'place' => 'Zone B',
            'address' => 'Street B',
            'phone_number' => '9876543219',
            'qr_payload' => route('shop.index', ['event' => 'EVT-STALLB02']),
            'is_active' => true,
        ]);
        $eventB->products()->sync([
            $burger->id => ['stock_status' => Product::STOCK_IN_STOCK],
        ]);

        // Storefront for Stall A shows Masala Chai (In Stock) and Cheese Burger (Out of Stock), NOT Margherita Pizza
        $shopResponse = $this->get(route('shop.index', ['event' => $eventA->code]));
        $shopResponse->assertOk();
        $shopResponse->assertSee('Masala Chai');
        $shopResponse->assertSee('Cheese Burger');
        $shopResponse->assertDontSee('Margherita Pizza');

        // API menu for Stall A returns only Stall A's 2 products with accurate availability
        $menuResponse = $this->getJson('/api/v1/menu?event=' . $eventA->code);
        $menuResponse->assertOk();
        $menuData = collect($menuResponse->json('data'))->keyBy('id');
        $this->assertCount(2, $menuData);
        $this->assertTrue($menuData[$chai->id]['available_for_ordering']);
        $this->assertFalse($menuData[$burger->id]['available_for_ordering']);

        // Cannot purchase unselected product (Margherita Pizza) on Stall A
        $unassignedOrder = $this->postJson('/api/v1/orders', [
            'event_code' => $eventA->code,
            'customer_name' => 'Rohan Kumar',
            'customer_mobile' => '9876543210',
            'items' => [
                ['product_id' => $pizza->id, 'quantity' => 1],
            ],
        ]);
        $unassignedOrder->assertStatus(422);

        // Cannot purchase out-of-stock product (Cheese Burger) on Stall A
        $outOfStockOrder = $this->postJson('/api/v1/orders', [
            'event_code' => $eventA->code,
            'customer_name' => 'Rohan Kumar',
            'customer_mobile' => '9876543210',
            'items' => [
                ['product_id' => $burger->id, 'quantity' => 1],
            ],
        ]);
        $outOfStockOrder->assertStatus(422);

        // CAN purchase Cheese Burger on Stall B where it is In Stock
        $validStallBOrder = $this->postJson('/api/v1/orders', [
            'event_code' => $eventB->code,
            'customer_name' => 'Rohan Kumar',
            'customer_mobile' => '9876543210',
            'items' => [
                ['product_id' => $burger->id, 'quantity' => 1],
            ],
        ]);
        $validStallBOrder->assertStatus(201);

        // Toggle Cheese Burger back to In Stock on Stall A via Admin Event route
        $this->actingAs($admin)
            ->patch(route('admin.events.products.toggle-stock', [$eventA, $burger]))
            ->assertRedirect();

        $this->assertDatabaseHas('event_product', [
            'event_id' => $eventA->id,
            'product_id' => $burger->id,
            'stock_status' => Product::STOCK_IN_STOCK,
        ]);
    }

    public function test_stall_handler_can_toggle_stock_only_for_assigned_event(): void
    {
        $handler = $this->createStallHandler();
        $product = $this->createProduct('Lemonade', 50.00);

        $assignedEvent = Event::create([
            'code' => 'EVT-STAFF01',
            'name' => 'Assigned Stall',
            'place' => 'North Gate',
            'address' => '1 North Ave',
            'phone_number' => '9876543210',
            'qr_payload' => route('shop.index', ['event' => 'EVT-STAFF01']),
            'is_active' => true,
        ]);
        $assignedEvent->products()->sync([$product->id => ['stock_status' => Product::STOCK_IN_STOCK]]);
        $handler->events()->attach($assignedEvent->id, ['is_active' => true, 'assigned_at' => now()]);

        $otherEvent = Event::create([
            'code' => 'EVT-OTHER02',
            'name' => 'Other Stall',
            'place' => 'South Gate',
            'address' => '2 South Ave',
            'phone_number' => '9876543211',
            'qr_payload' => route('shop.index', ['event' => 'EVT-OTHER02']),
            'is_active' => true,
        ]);
        $otherEvent->products()->sync([$product->id => ['stock_status' => Product::STOCK_IN_STOCK]]);

        $this->actingAs($handler)
            ->patch(route('admin.stall.products.toggle-stock', [$assignedEvent, $product]))
            ->assertRedirect();

        $this->assertDatabaseHas('event_product', [
            'event_id' => $assignedEvent->id,
            'product_id' => $product->id,
            'stock_status' => Product::STOCK_OUT_OF_STOCK,
        ]);

        $this->actingAs($handler)
            ->patch(route('admin.stall.products.toggle-stock', [$otherEvent, $product]))
            ->assertStatus(403);
    }
}
