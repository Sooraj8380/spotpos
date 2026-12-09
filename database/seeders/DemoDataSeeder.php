<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PrinterJob;
use App\Models\Product;
use App\Models\Token;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (Product::query()->exists()) {
            return;
        }

        $productsData = [
            ['name' => 'Signature Cold Brew Coffee', 'price' => 180.00, 'gst_percentage' => 5.00, 'discount_percentage' => 0.00, 'stock_status' => 'in_stock', 'is_active' => true, 'description' => 'Slow-steeped 18-hour single-origin cold brew served over clear ice.'],
            ['name' => 'Classic Masala Chai', 'price' => 70.00, 'gst_percentage' => 5.00, 'discount_percentage' => 0.00, 'stock_status' => 'in_stock', 'is_active' => true, 'description' => 'Freshly brewed Assam tea infused with crushed cardamom and ginger.'],
            ['name' => 'Paneer Tikka Croissant', 'price' => 240.00, 'gst_percentage' => 5.00, 'discount_percentage' => 10.00, 'stock_status' => 'in_stock', 'is_active' => true, 'description' => 'Flaky butter croissant stuffed with smoky spiced paneer tikka.'],
            ['name' => 'Margherita Wood-Fired Pizza', 'price' => 360.00, 'gst_percentage' => 5.00, 'discount_percentage' => 5.00, 'stock_status' => 'in_stock', 'is_active' => true, 'description' => 'San Marzano tomato sauce, fresh mozzarella, and basil leaves.'],
            ['name' => 'Truffle Parmesan Fries', 'price' => 190.00, 'gst_percentage' => 5.00, 'discount_percentage' => 0.00, 'stock_status' => 'in_stock', 'is_active' => true, 'description' => 'Crispy golden fries tossed with truffle oil and aged parmesan.'],
            ['name' => 'Belgian Dark Chocolate Brownie', 'price' => 160.00, 'gst_percentage' => 18.00, 'discount_percentage' => 0.00, 'stock_status' => 'in_stock', 'is_active' => true, 'description' => 'Warm fudgy brownie crafted with 70% Belgian dark chocolate.'],
            ['name' => 'Avocado Sourdough Toast', 'price' => 280.00, 'gst_percentage' => 5.00, 'discount_percentage' => 0.00, 'stock_status' => 'out_of_stock', 'is_active' => true, 'description' => 'Toasted country sourdough topped with smashed Hass avocado and chili flakes.'],
            ['name' => 'Mango Passionfruit Smoothie', 'price' => 210.00, 'gst_percentage' => 12.00, 'discount_percentage' => 15.00, 'stock_status' => 'out_of_stock', 'is_active' => true, 'description' => 'Refreshing Alphonso mango blended with tangy passionfruit pulp.'],
            ['name' => 'Peri Peri Chicken Wrap', 'price' => 250.00, 'gst_percentage' => 5.00, 'discount_percentage' => 0.00, 'stock_status' => 'in_stock', 'is_active' => true, 'description' => 'Grilled peri-peri chicken, crisp lettuce, and garlic aioli in a tortilla wrap.'],
            ['name' => 'Hazelnut Cappuccino', 'price' => 195.00, 'gst_percentage' => 5.00, 'discount_percentage' => 0.00, 'stock_status' => 'in_stock', 'is_active' => true, 'description' => 'Double espresso shot topped with velvety microfoam and roasted hazelnut.'],
        ];

        $products = [];
        foreach ($productsData as $index => $item) {
            $products[] = Product::create(array_merge($item, [
                'slug' => Str::slug($item['name']),
                'sort_order' => $index + 1,
            ]));
        }

        $customers = [
            ['Aarav Sharma', '+919811112233'],
            ['Priya Nair', '+919822223344'],
            ['Rohan Mehta', '+919833334455'],
            ['Sneha Iyer', '+919844445566'],
            ['Vikram Patel', '+919855556677'],
            ['Ananya Rao', '+919866667788'],
            ['Kabir Verma', '+919877778899'],
            ['Meera Joshi', '+919888889900'],
        ];

        $now = Carbon::now();
        $scenarios = [
            ['daysAgo' => 14, 'hour' => 10, 'order_status' => Order::STATUS_COMPLETED, 'payment_status' => Payment::STATUS_SUCCESS, 'method' => 'upi'],
            ['daysAgo' => 12, 'hour' => 13, 'order_status' => Order::STATUS_COMPLETED, 'payment_status' => Payment::STATUS_SUCCESS, 'method' => 'card'],
            ['daysAgo' => 10, 'hour' => 18, 'order_status' => Order::STATUS_COMPLETED, 'payment_status' => Payment::STATUS_SUCCESS, 'method' => 'upi'],
            ['daysAgo' => 8, 'hour' => 12, 'order_status' => Order::STATUS_REFUNDED, 'payment_status' => Payment::STATUS_REFUNDED, 'method' => 'upi'],
            ['daysAgo' => 6, 'hour' => 16, 'order_status' => Order::STATUS_COMPLETED, 'payment_status' => Payment::STATUS_SUCCESS, 'method' => 'netbanking'],
            ['daysAgo' => 5, 'hour' => 19, 'order_status' => Order::STATUS_COMPLETED, 'payment_status' => Payment::STATUS_SUCCESS, 'method' => 'upi'],
            ['daysAgo' => 3, 'hour' => 11, 'order_status' => Order::STATUS_COMPLETED, 'payment_status' => Payment::STATUS_SUCCESS, 'method' => 'card'],
            ['daysAgo' => 2, 'hour' => 14, 'order_status' => Order::STATUS_CANCELLED, 'payment_status' => Payment::STATUS_FAILED, 'method' => 'upi'],
            ['daysAgo' => 1, 'hour' => 17, 'order_status' => Order::STATUS_COMPLETED, 'payment_status' => Payment::STATUS_SUCCESS, 'method' => 'upi'],
            ['daysAgo' => 0, 'hour' => 9, 'order_status' => Order::STATUS_COMPLETED, 'payment_status' => Payment::STATUS_SUCCESS, 'method' => 'upi'],
            ['daysAgo' => 0, 'hour' => 10, 'order_status' => Order::STATUS_READY_FOR_COLLECTION, 'payment_status' => Payment::STATUS_SUCCESS, 'method' => 'card'],
            ['daysAgo' => 0, 'hour' => 11, 'order_status' => Order::STATUS_PREPARING, 'payment_status' => Payment::STATUS_SUCCESS, 'method' => 'upi'],
            ['daysAgo' => 0, 'hour' => 11, 'order_status' => Order::STATUS_ORDER_RECEIVED, 'payment_status' => Payment::STATUS_SUCCESS, 'method' => 'wallet'],
            ['daysAgo' => 0, 'hour' => 12, 'order_status' => Order::STATUS_PAYMENT_PENDING, 'payment_status' => Payment::STATUS_PENDING, 'method' => null],
        ];

        $inStockProducts = collect($products)->where('stock_status', Product::STOCK_IN_STOCK)->values();
        $dailyTokenCounter = [];

        foreach ($scenarios as $idx => $scenario) {
            $orderedAt = $now->copy()->subDays($scenario['daysAgo'])->setTime($scenario['hour'], ($idx * 13) % 59, 0);
            if ($orderedAt->isFuture()) {
                $orderedAt = $now->copy()->subMinutes(($idx + 1) * 8);
            }

            $customer = $customers[$idx % count($customers)];
            $selected = $inStockProducts->random(rand(2, 3));

            $subtotal = 0;
            $totalDiscount = 0;
            $totalGst = 0;
            $totalProducts = 0;
            $itemsBuffer = [];

            foreach ($selected as $product) {
                $qty = rand(1, 3);
                $lineBase = round((float) $product->price * $qty, 2);
                $lineDiscount = round($lineBase * ((float) $product->discount_percentage / 100), 2);
                $taxable = round($lineBase - $lineDiscount, 2);
                $lineGst = round($taxable * ((float) $product->gst_percentage / 100), 2);
                $lineTotal = round($taxable + $lineGst, 2);

                $subtotal += $lineBase;
                $totalDiscount += $lineDiscount;
                $totalGst += $lineGst;
                $totalProducts += $qty;

                $itemsBuffer[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => $product->price,
                    'gst_percentage' => $product->gst_percentage,
                    'discount_percentage' => $product->discount_percentage,
                    'quantity' => $qty,
                    'discount_amount' => $lineDiscount,
                    'gst_amount' => $lineGst,
                    'line_total' => $lineTotal,
                ];
            }

            $grandTotal = round($subtotal - $totalDiscount + $totalGst, 2);
            $orderNumber = sprintf('ORD-%s-%04d', $orderedAt->format('Ymd'), $idx + 1);
            $isPaidOrBeyond = in_array($scenario['payment_status'], [Payment::STATUS_SUCCESS, Payment::STATUS_REFUNDED], true);

            $order = Order::create([
                'order_number' => $orderNumber,
                'token_number' => null,
                'customer_name' => $customer[0],
                'customer_mobile' => $customer[1],
                'total_products' => $totalProducts,
                'subtotal' => $subtotal,
                'gst_amount' => $totalGst,
                'discount_amount' => $totalDiscount,
                'total_amount' => $grandTotal,
                'payment_status' => $scenario['payment_status'],
                'order_status' => $scenario['order_status'],
                'source' => 'qr_menu',
                'ordered_at' => $orderedAt,
                'paid_at' => $isPaidOrBeyond ? $orderedAt->copy()->addMinutes(1) : null,
                'completed_at' => $scenario['order_status'] === Order::STATUS_COMPLETED ? $orderedAt->copy()->addMinutes(14) : null,
            ]);

            foreach ($itemsBuffer as $itemRow) {
                OrderItem::create(array_merge($itemRow, ['order_id' => $order->id]));
            }

            $rzpOrderId = 'order_' . Str::random(14);
            $rzpPaymentId = $scenario['payment_status'] !== Payment::STATUS_PENDING ? 'pay_' . Str::random(14) : null;

            Payment::create([
                'order_id' => $order->id,
                'razorpay_order_id' => $rzpOrderId,
                'razorpay_payment_id' => $rzpPaymentId,
                'razorpay_signature' => $isPaidOrBeyond ? hash('sha256', $rzpOrderId . '|' . $rzpPaymentId) : null,
                'amount' => $grandTotal,
                'currency' => 'INR',
                'payment_method' => $scenario['method'],
                'status' => $scenario['payment_status'],
                'refunded_amount' => $scenario['payment_status'] === Payment::STATUS_REFUNDED ? $grandTotal : 0.00,
                'refund_id' => $scenario['payment_status'] === Payment::STATUS_REFUNDED ? 'rfnd_' . Str::random(12) : null,
                'refunded_at' => $scenario['payment_status'] === Payment::STATUS_REFUNDED ? $orderedAt->copy()->addHours(2) : null,
                'verified_at' => $isPaidOrBeyond ? $orderedAt->copy()->addMinutes(1) : null,
                'payment_date' => $scenario['payment_status'] !== Payment::STATUS_PENDING ? $orderedAt->copy()->addMinutes(1) : null,
                'failure_reason' => $scenario['payment_status'] === Payment::STATUS_FAILED ? 'Payment declined by issuing bank' : null,
                'verification_payload' => $isPaidOrBeyond ? ['verified_via' => 'razorpay_signature', 'captured' => true] : null,
            ]);

            if ($isPaidOrBeyond) {
                $dateKey = $orderedAt->format('Y-m-d');
                $dailyTokenCounter[$dateKey] = ($dailyTokenCounter[$dateKey] ?? 0) + 1;
                $seq = $dailyTokenCounter[$dateKey];
                $tokenNumber = sprintf('TKN-%03d', $seq);

                $tokenStatus = match ($scenario['order_status']) {
                    Order::STATUS_PREPARING => Token::STATUS_PREPARING,
                    Order::STATUS_READY_FOR_COLLECTION => Token::STATUS_READY,
                    Order::STATUS_COMPLETED => Token::STATUS_COMPLETED,
                    Order::STATUS_REFUNDED, Order::STATUS_CANCELLED => Token::STATUS_CANCELLED,
                    default => Token::STATUS_ACTIVE,
                };

                $token = Token::create([
                    'order_id' => $order->id,
                    'event_id' => null,
                    'token_number' => $tokenNumber,
                    'token_scope' => 'date:' . $dateKey,
                    'token_date' => $dateKey,
                    'sequence_number' => $seq,
                    'status' => $tokenStatus,
                    'issued_at' => $orderedAt->copy()->addMinutes(1),
                    'printed_count' => 1,
                    'last_printed_at' => $orderedAt->copy()->addMinutes(1),
                ]);

                $order->update(['token_number' => $tokenNumber]);

                PrinterJob::create([
                    'order_id' => $order->id,
                    'token_id' => $token->id,
                    'job_type' => PrinterJob::TYPE_TOKEN_RECEIPT,
                    'printer_name' => 'POS-80 Thermal',
                    'printer_connection' => 'network',
                    'status' => PrinterJob::STATUS_SUCCESS,
                    'payload' => "TOKEN: {$tokenNumber} | ORDER: {$orderNumber} | TOTAL: INR {$grandTotal}",
                    'attempts' => 1,
                    'printed_at' => $orderedAt->copy()->addMinutes(1),
                ]);
            }
        }
    }
}
