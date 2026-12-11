<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Token;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class AnalyticsService
{
    public const PENDING_ORDER_STATUSES = [
        Order::STATUS_PAYMENT_PENDING,
        Order::STATUS_PAID,
        Order::STATUS_ORDER_RECEIVED,
        Order::STATUS_PREPARING,
        Order::STATUS_READY_FOR_COLLECTION,
    ];

    private function isSqlite(): bool
    {
        return DB::connection()->getDriverName() === 'sqlite';
    }

    private function yearMonthSql(string $column): string
    {
        return $this->isSqlite()
            ? "strftime('%Y-%m', {$column})"
            : "DATE_FORMAT({$column}, '%Y-%m')";
    }

    private function yearWeekSql(string $column): string
    {
        return $this->isSqlite()
            ? "strftime('%Y%W', {$column})"
            : "YEARWEEK({$column}, 1)";
    }

    private function hourSql(string $column): string
    {
        return $this->isSqlite()
            ? "CAST(strftime('%H', {$column}) AS INTEGER)"
            : "HOUR({$column})";
    }

    /**
     * Net verified revenue expression accounting for refunds.
     */
    private function netRevenueSql(string $table = 'payments'): string
    {
        $maxFunc = $this->isSqlite() ? 'MAX' : 'GREATEST';

        return "COALESCE(SUM(CASE
            WHEN {$table}.status = 'success' THEN {$table}.amount
            WHEN {$table}.status = 'refunded' THEN {$maxFunc}(0, {$table}.amount - {$table}.refunded_amount)
            ELSE 0
        END), 0)";
    }

    private function scopePaymentsToEvent(Builder $query, ?int $eventId): Builder
    {
        if ($eventId === null) {
            return $query;
        }

        return $query->whereHas('order', fn (Builder $oq) => $oq->where('event_id', $eventId));
    }

    public function resolveDateRange(mixed $rawStart, mixed $rawEnd, Carbon $defaultStart, Carbon $defaultEnd): array
    {
        $startDate = $this->parseDate($rawStart, $defaultStart)->startOfDay();
        $endDate = $this->parseDate($rawEnd, $defaultEnd)->endOfDay();

        if ($startDate->gt($endDate)) {
            [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
        }

        // Prevent CPU/memory exhaustion on huge arbitrary date spans.
        if ($startDate->diffInDays($endDate) > 366) {
            $startDate = $endDate->copy()->subDays(365)->startOfDay();
        }

        return [$startDate, $endDate];
    }

    private function parseDate(mixed $input, Carbon $fallback): Carbon
    {
        if (! is_string($input) || trim($input) === '') {
            return $fallback->copy();
        }

        try {
            return Carbon::parse($input);
        } catch (Throwable) {
            return $fallback->copy();
        }
    }

    public function getEventBreakdown(?Carbon $startDate = null, ?Carbon $endDate = null): Collection
    {
        $events = Event::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $orderStats = Order::query()
            ->whereNotNull('event_id')
            ->when($startDate && $endDate, fn (Builder $q) => $q->whereBetween('ordered_at', [$startDate, $endDate]))
            ->selectRaw(
                'event_id, COUNT(*) as total_orders, '
                . "SUM(CASE WHEN payment_status = ? THEN 1 ELSE 0 END) as paid_orders, "
                . "SUM(CASE WHEN order_status = ? THEN 1 ELSE 0 END) as completed_orders, "
                . "COALESCE(SUM(CASE WHEN payment_status = ? THEN total_amount ELSE 0 END), 0) as paid_revenue",
                [Payment::STATUS_SUCCESS, Order::STATUS_COMPLETED, Payment::STATUS_SUCCESS]
            )
            ->groupBy('event_id')
            ->get()
            ->keyBy('event_id');

        $activeTokenCounts = Token::query()
            ->whereNotNull('event_id')
            ->whereIn('status', [Token::STATUS_ACTIVE, Token::STATUS_PREPARING, Token::STATUS_READY])
            ->selectRaw('event_id, COUNT(*) as active_tokens')
            ->groupBy('event_id')
            ->pluck('active_tokens', 'event_id');

        return $events->map(function (Event $event) use ($orderStats, $activeTokenCounts): array {
            $stat = $orderStats->get($event->id);

            return [
                'event' => $event,
                'total_orders' => (int) ($stat->total_orders ?? 0),
                'paid_orders' => (int) ($stat->paid_orders ?? 0),
                'completed_orders' => (int) ($stat->completed_orders ?? 0),
                'paid_revenue' => round((float) ($stat->paid_revenue ?? 0), 2),
                'active_tokens' => (int) ($activeTokenCounts[$event->id] ?? 0),
            ];
        });
    }

    public function getDashboardData(?int $eventId = null): array
    {
        $now = Carbon::now();
        $todayStart = $now->copy()->startOfDay();
        $monthStart = $now->copy()->startOfMonth();

        $totalProducts = Product::query()->count();
        $inStockProducts = Product::query()->inStock()->count();
        $outOfStockProducts = Product::query()->outOfStock()->count();

        $ordersBase = Order::query()->when($eventId !== null, fn (Builder $q) => $q->where('event_id', $eventId));

        $totalOrders = (clone $ordersBase)->count();
        $todaysOrders = (clone $ordersBase)->where('ordered_at', '>=', $todayStart)->count();
        $pendingOrders = (clone $ordersBase)->where('payment_status', '!=', Payment::STATUS_SUCCESS)->count();
        $completedOrders = (clone $ordersBase)->where('payment_status', Payment::STATUS_SUCCESS)->count();

        $netExpr = $this->netRevenueSql('payments');
        $paymentsBase = $this->scopePaymentsToEvent(
            Payment::query()->whereIn('status', [Payment::STATUS_SUCCESS, Payment::STATUS_REFUNDED]),
            $eventId
        );

        $totalSales = (float) (clone $paymentsBase)
            ->selectRaw("{$netExpr} as total")
            ->value('total');

        $todaysSales = (float) (clone $paymentsBase)
            ->where('payment_date', '>=', $todayStart)
            ->selectRaw("{$netExpr} as total")
            ->value('total');

        $monthlySales = (float) (clone $paymentsBase)
            ->where('payment_date', '>=', $monthStart)
            ->selectRaw("{$netExpr} as total")
            ->value('total');

        $dailyRangeStart = $now->copy()->subDays(13)->startOfDay();
        $dailySalesRows = (clone $paymentsBase)
            ->where('payment_date', '>=', $dailyRangeStart)
            ->selectRaw("DATE(payment_date) as day, {$netExpr} as total")
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day');

        $dailyOrdersRows = (clone $ordersBase)
            ->where('ordered_at', '>=', $dailyRangeStart)
            ->selectRaw('DATE(ordered_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day');

        $dailyLabels = [];
        $dailySalesSeries = [];
        $dailyOrdersSeries = [];
        for ($i = 13; $i >= 0; $i--) {
            $date = $now->copy()->subDays($i);
            $key = $date->format('Y-m-d');
            $dailyLabels[] = $date->format('d M');
            $dailySalesSeries[] = round((float) ($dailySalesRows[$key] ?? 0), 2);
            $dailyOrdersSeries[] = (int) ($dailyOrdersRows[$key] ?? 0);
        }

        $monthlyStart = $now->copy()->subMonths(11)->startOfMonth();
        $ymExpr = $this->yearMonthSql('payment_date');
        $monthlySalesRows = (clone $paymentsBase)
            ->where('payment_date', '>=', $monthlyStart)
            ->selectRaw("{$ymExpr} as ym, {$netExpr} as total")
            ->groupBy('ym')
            ->orderBy('ym')
            ->pluck('total', 'ym');

        $monthlyLabels = [];
        $monthlySalesSeries = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = $now->copy()->subMonths($i);
            $key = $m->format('Y-m');
            $monthlyLabels[] = $m->format('M Y');
            $monthlySalesSeries[] = round((float) ($monthlySalesRows[$key] ?? 0), 2);
        }

        $bestSellingProducts = $this->getBestSellingProducts(null, null, 6, $eventId);
        $paymentStatusOverview = (clone $ordersBase)
            ->selectRaw('payment_status, COUNT(*) as count')
            ->groupBy('payment_status')
            ->pluck('count', 'payment_status')
            ->toArray();

        return [
            'cards' => [
                'total_products' => $totalProducts,
                'in_stock_products' => $inStockProducts,
                'out_of_stock_products' => $outOfStockProducts,
                'total_orders' => $totalOrders,
                'todays_orders' => $todaysOrders,
                'pending_orders' => $pendingOrders,
                'completed_orders' => $completedOrders,
                'total_sales' => round($totalSales, 2),
                'todays_sales' => round($todaysSales, 2),
                'monthly_sales' => round($monthlySales, 2),
            ],
            'charts' => [
                'daily_labels' => $dailyLabels,
                'daily_sales' => $dailySalesSeries,
                'daily_orders' => $dailyOrdersSeries,
                'monthly_labels' => $monthlyLabels,
                'monthly_sales' => $monthlySalesSeries,
                'product_labels' => $bestSellingProducts->pluck('product_name')->toArray(),
                'product_sales' => $bestSellingProducts->pluck('revenue')->map(fn ($v) => round((float) $v, 2))->toArray(),
            ],
            'recent_orders' => (clone $ordersBase)->with(['token', 'latestPayment', 'event'])->latest('ordered_at')->limit(8)->get(),
            'latest_transactions' => $this->scopePaymentsToEvent(Payment::query()->with(['order.event']), $eventId)->latest('created_at')->limit(8)->get(),
            'best_selling_products' => $bestSellingProducts,
            'payment_status_overview' => $paymentStatusOverview,
        ];
    }

    public function getOrderAnalytics(Carbon $startDate, Carbon $endDate, ?int $eventId = null): array
    {
        $now = Carbon::now();
        $eventOrders = Order::query()->when($eventId !== null, fn (Builder $q) => $q->where('event_id', $eventId));
        $baseQuery = (clone $eventOrders)->whereBetween('ordered_at', [$startDate, $endDate]);

        $totalOrders = (clone $baseQuery)->count();
        $todaysOrders = (clone $eventOrders)->where('ordered_at', '>=', $now->copy()->startOfDay())->count();
        $weeklyOrders = (clone $eventOrders)->where('ordered_at', '>=', $now->copy()->startOfWeek())->count();
        $monthlyOrders = (clone $eventOrders)->where('ordered_at', '>=', $now->copy()->startOfMonth())->count();

        $pendingOrders = (clone $baseQuery)->where('payment_status', Payment::STATUS_PENDING)->count();
        $completedOrders = (clone $baseQuery)->where('payment_status', Payment::STATUS_SUCCESS)->count();
        $cancelledOrders = (clone $baseQuery)->whereIn('payment_status', [Payment::STATUS_FAILED, Payment::STATUS_REFUNDED])->count();
        $avgOrderValue = (float) ((clone $baseQuery)->where('payment_status', Payment::STATUS_SUCCESS)->avg('total_amount') ?? 0);

        // Daily order trends
        $dailyRows = (clone $baseQuery)
            ->selectRaw('DATE(ordered_at) as day, COUNT(*) as count')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('count', 'day');

        $dailyLabels = [];
        $dailyCounts = [];
        $cursor = $startDate->copy()->startOfDay();
        $endCursor = $endDate->copy()->startOfDay();
        while ($cursor->lte($endCursor)) {
            $k = $cursor->format('Y-m-d');
            $dailyLabels[] = $cursor->format('d M');
            $dailyCounts[] = (int) ($dailyRows[$k] ?? 0);
            $cursor->addDay();
        }

        // Weekly order trends (last 8 weeks)
        $weeklyStart = $now->copy()->subWeeks(7)->startOfWeek();
        $ywExpr = $this->yearWeekSql('ordered_at');
        $weeklyRows = (clone $eventOrders)
            ->where('ordered_at', '>=', $weeklyStart)
            ->selectRaw("{$ywExpr} as yw, COUNT(*) as count")
            ->groupBy('yw')
            ->orderBy('yw')
            ->pluck('count', 'yw');

        $weeklyLabels = [];
        $weeklyCounts = [];
        for ($i = 7; $i >= 0; $i--) {
            $wk = $now->copy()->subWeeks($i)->startOfWeek();
            $ywKey = $wk->format('oW');
            $weeklyLabels[] = 'Wk ' . $wk->format('d M');
            $weeklyCounts[] = (int) ($weeklyRows[$ywKey] ?? 0);
        }

        // Monthly order trends (last 12 months)
        $monthlyStart = $now->copy()->subMonths(11)->startOfMonth();
        $ymOrdersExpr = $this->yearMonthSql('ordered_at');
        $monthlyRows = (clone $eventOrders)
            ->where('ordered_at', '>=', $monthlyStart)
            ->selectRaw("{$ymOrdersExpr} as ym, COUNT(*) as count")
            ->groupBy('ym')
            ->orderBy('ym')
            ->pluck('count', 'ym');

        $monthlyLabels = [];
        $monthlyCounts = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = $now->copy()->subMonths($i);
            $monthlyLabels[] = $m->format('M Y');
            $monthlyCounts[] = (int) ($monthlyRows[$m->format('Y-m')] ?? 0);
        }

        // Payment status distribution
        $statusCounts = (clone $baseQuery)
            ->selectRaw('payment_status, COUNT(*) as count')
            ->groupBy('payment_status')
            ->pluck('count', 'payment_status');

        $statusLabels = [];
        $statusData = [];
        foreach (Order::PAYMENT_STATUSES as $code => $label) {
            $statusLabels[] = $label;
            $statusData[] = (int) ($statusCounts[$code] ?? 0);
        }

        // Peak ordering hours (0..23)
        $hrExpr = $this->hourSql('ordered_at');
        $hourRows = (clone $baseQuery)
            ->selectRaw("{$hrExpr} as hr, COUNT(*) as count")
            ->groupBy('hr')
            ->orderBy('hr')
            ->pluck('count', 'hr');

        $hourLabels = [];
        $hourCounts = [];
        for ($h = 0; $h < 24; $h++) {
            $hourLabels[] = sprintf('%02d:00', $h);
            $hourCounts[] = (int) ($hourRows[$h] ?? 0);
        }

        return [
            'cards' => [
                'total_orders' => $totalOrders,
                'todays_orders' => $todaysOrders,
                'weekly_orders' => $weeklyOrders,
                'monthly_orders' => $monthlyOrders,
                'pending_orders' => $pendingOrders,
                'completed_orders' => $completedOrders,
                'cancelled_orders' => $cancelledOrders,
                'avg_order_value' => round($avgOrderValue, 2),
            ],
            'charts' => [
                'daily_labels' => $dailyLabels,
                'daily_counts' => $dailyCounts,
                'weekly_labels' => $weeklyLabels,
                'weekly_counts' => $weeklyCounts,
                'monthly_labels' => $monthlyLabels,
                'monthly_counts' => $monthlyCounts,
                'status_labels' => $statusLabels,
                'status_data' => $statusData,
                'hour_labels' => $hourLabels,
                'hour_counts' => $hourCounts,
            ],
        ];
    }

    public function getSalesAnalytics(Carbon $startDate, Carbon $endDate, ?string $paymentStatus = null, ?int $eventId = null): array
    {
        $now = Carbon::now();
        $netExpr = $this->netRevenueSql('payments');

        $verifiedStatuses = [Payment::STATUS_SUCCESS, Payment::STATUS_REFUNDED];
        $rangePayments = $this->scopePaymentsToEvent(
            Payment::query()
                ->whereBetween(DB::raw('COALESCE(payment_date, created_at)'), [$startDate, $endDate])
                ->when($paymentStatus && $paymentStatus !== 'all', function (Builder $q) use ($paymentStatus): void {
                    $q->where('status', $paymentStatus);
                }),
            $eventId
        );

        $verifiedBase = $this->scopePaymentsToEvent(
            Payment::query()->whereIn('status', $verifiedStatuses),
            $eventId
        );

        $totalRevenue = (float) (clone $verifiedBase)
            ->whereBetween(DB::raw('COALESCE(payment_date, created_at)'), [$startDate, $endDate])
            ->when($paymentStatus && $paymentStatus !== 'all', fn (Builder $q) => $q->where('status', $paymentStatus))
            ->selectRaw("{$netExpr} as total")
            ->value('total');

        $todaysRevenue = (float) (clone $verifiedBase)
            ->where('payment_date', '>=', $now->copy()->startOfDay())
            ->selectRaw("{$netExpr} as total")
            ->value('total');

        $weeklyRevenue = (float) (clone $verifiedBase)
            ->where('payment_date', '>=', $now->copy()->startOfWeek())
            ->selectRaw("{$netExpr} as total")
            ->value('total');

        $monthlyRevenue = (float) (clone $verifiedBase)
            ->where('payment_date', '>=', $now->copy()->startOfMonth())
            ->selectRaw("{$netExpr} as total")
            ->value('total');

        // GST & Discounts from verified paid orders (excluding fully refunded)
        $orderAggregates = Order::query()
            ->when($eventId !== null, fn (Builder $q) => $q->where('event_id', $eventId))
            ->where('payment_status', Payment::STATUS_SUCCESS)
            ->whereBetween('ordered_at', [$startDate, $endDate])
            ->selectRaw('COALESCE(SUM(gst_amount), 0) as total_gst, COALESCE(SUM(discount_amount), 0) as total_discount, COALESCE(AVG(total_amount), 0) as avg_order_value')
            ->first();

        // Daily sales chart
        $dailyRows = (clone $verifiedBase)
            ->whereBetween('payment_date', [$startDate, $endDate])
            ->when($paymentStatus && $paymentStatus !== 'all', fn (Builder $q) => $q->where('status', $paymentStatus))
            ->selectRaw("DATE(payment_date) as day, {$netExpr} as total")
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day');

        $dailyLabels = [];
        $dailySales = [];
        $cursor = $startDate->copy()->startOfDay();
        $endCursor = $endDate->copy()->startOfDay();
        while ($cursor->lte($endCursor)) {
            $k = $cursor->format('Y-m-d');
            $dailyLabels[] = $cursor->format('d M');
            $dailySales[] = round((float) ($dailyRows[$k] ?? 0), 2);
            $cursor->addDay();
        }

        // Weekly sales chart (last 8 weeks)
        $weeklyStart = $now->copy()->subWeeks(7)->startOfWeek();
        $ywPayExpr = $this->yearWeekSql('payment_date');
        $weeklyRows = (clone $verifiedBase)
            ->where('payment_date', '>=', $weeklyStart)
            ->selectRaw("{$ywPayExpr} as yw, {$netExpr} as total")
            ->groupBy('yw')
            ->orderBy('yw')
            ->pluck('total', 'yw');

        $weeklyLabels = [];
        $weeklySales = [];
        for ($i = 7; $i >= 0; $i--) {
            $wk = $now->copy()->subWeeks($i)->startOfWeek();
            $weeklyLabels[] = 'Wk ' . $wk->format('d M');
            $weeklySales[] = round((float) ($weeklyRows[$wk->format('oW')] ?? 0), 2);
        }

        // Monthly sales chart (last 12 months)
        $monthlyStart = $now->copy()->subMonths(11)->startOfMonth();
        $ymPayExpr = $this->yearMonthSql('payment_date');
        $monthlyRows = (clone $verifiedBase)
            ->where('payment_date', '>=', $monthlyStart)
            ->selectRaw("{$ymPayExpr} as ym, {$netExpr} as total")
            ->groupBy('ym')
            ->orderBy('ym')
            ->pluck('total', 'ym');

        $monthlyLabels = [];
        $monthlySales = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = $now->copy()->subMonths($i);
            $monthlyLabels[] = $m->format('M Y');
            $monthlySales[] = round((float) ($monthlyRows[$m->format('Y-m')] ?? 0), 2);
        }

        $bestSellingProducts = $this->getBestSellingProducts($startDate, $endDate, 10, $eventId);

        $salesTable = (clone $rangePayments)
            ->with(['order.token', 'order.event'])
            ->latest(DB::raw('COALESCE(payment_date, created_at)'))
            ->get();

        return [
            'cards' => [
                'total_revenue' => round($totalRevenue, 2),
                'todays_revenue' => round($todaysRevenue, 2),
                'weekly_revenue' => round($weeklyRevenue, 2),
                'monthly_revenue' => round($monthlyRevenue, 2),
                'total_gst' => round((float) ($orderAggregates->total_gst ?? 0), 2),
                'total_discounts' => round((float) ($orderAggregates->total_discount ?? 0), 2),
                'avg_order_value' => round((float) ($orderAggregates->avg_order_value ?? 0), 2),
            ],
            'charts' => [
                'daily_labels' => $dailyLabels,
                'daily_sales' => $dailySales,
                'weekly_labels' => $weeklyLabels,
                'weekly_sales' => $weeklySales,
                'monthly_labels' => $monthlyLabels,
                'monthly_sales' => $monthlySales,
                'product_labels' => $bestSellingProducts->pluck('product_name')->toArray(),
                'product_sales' => $bestSellingProducts->pluck('revenue')->map(fn ($v) => round((float) $v, 2))->toArray(),
            ],
            'best_selling_products' => $bestSellingProducts,
            'sales_rows' => $salesTable,
        ];
    }

    public function getBestSellingProducts(?Carbon $startDate = null, ?Carbon $endDate = null, int $limit = 10, ?int $eventId = null): Collection
    {
        return OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.payment_status', Payment::STATUS_SUCCESS)
            ->when($eventId !== null, fn (Builder $q) => $q->where('orders.event_id', $eventId))
            ->when($startDate && $endDate, fn (Builder $q) => $q->whereBetween('orders.ordered_at', [$startDate, $endDate]))
            ->selectRaw('
                order_items.product_id,
                order_items.product_name,
                SUM(order_items.quantity) as total_qty,
                SUM(order_items.line_total) as revenue,
                SUM(order_items.gst_amount) as gst_collected
            ')
            ->groupBy('order_items.product_id', 'order_items.product_name')
            ->orderByDesc('total_qty')
            ->limit($limit)
            ->get();
    }
}
