@php
    $activeTab = $activeTab ?? 'overview';
    $counts = $eventCounts ?? [
        'orders' => $event->orders()->count(),
        'tokens' => $event->tokens()->count(),
        'payments' => \App\Models\Payment::query()->whereHas('order', fn ($oq) => $oq->where('event_id', $event->id))->count(),
    ];
@endphp

<div class="event-nav-tabs">
    <a href="{{ route('admin.events.show', $event) }}"
       class="btn btn-sm {{ $activeTab === 'overview' ? 'btn-primary' : 'btn-outline-secondary' }}">
        <i class="bi bi-grid-1x2 me-1"></i> Event Overview
    </a>
    <a href="{{ route('admin.events.orders', $event) }}"
       class="btn btn-sm {{ $activeTab === 'orders' ? 'btn-primary' : 'btn-outline-primary' }}">
        <i class="bi bi-receipt-cutoff me-1"></i> Orders
        <span class="badge {{ $activeTab === 'orders' ? 'bg-white text-primary' : 'bg-primary-subtle text-primary' }} ms-1">{{ number_format($counts['orders']) }}</span>
    </a>
    <a href="{{ route('admin.events.tokens', $event) }}"
       class="btn btn-sm {{ $activeTab === 'tokens' ? 'btn-primary' : 'btn-outline-primary' }}">
        <i class="bi bi-ticket-perforated me-1"></i> Tokens
        <span class="badge {{ $activeTab === 'tokens' ? 'bg-white text-primary' : 'bg-primary-subtle text-primary' }} ms-1">{{ number_format($counts['tokens']) }}</span>
    </a>
    <a href="{{ route('admin.events.payments', $event) }}"
       class="btn btn-sm {{ $activeTab === 'payments' ? 'btn-primary' : 'btn-outline-primary' }}">
        <i class="bi bi-credit-card-2-front me-1"></i> Payments
        <span class="badge {{ $activeTab === 'payments' ? 'bg-white text-primary' : 'bg-primary-subtle text-primary' }} ms-1">{{ number_format($counts['payments']) }}</span>
    </a>
    @if (auth()->user()?->isStrictSuperAdmin())
        <a href="{{ route('admin.events.order-analytics', $event) }}"
           class="btn btn-sm {{ $activeTab === 'order-analytics' ? 'btn-primary' : 'btn-outline-primary' }}">
            <i class="bi bi-bar-chart-line me-1"></i> Order Analytics
        </a>
        <a href="{{ route('admin.events.sales-analytics', $event) }}"
           class="btn btn-sm {{ $activeTab === 'sales-analytics' ? 'btn-primary' : 'btn-outline-primary' }}">
            <i class="bi bi-graph-up-arrow me-1"></i> Sales Analytics
        </a>
    @endif
</div>
