@php
    $activeTab = $activeTab ?? 'overview';
    $counts = $eventCounts ?? [
        'orders' => $event->orders()->count(),
        'tokens' => $event->tokens()->count(),
        'payments' => \App\Models\Payment::query()->whereHas('order', fn ($oq) => $oq->where('event_id', $event->id))->count(),
    ];
@endphp

<div class="saas-card mb-2">
    <div class="saas-card-body py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="min-w-0">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h3 class="h6 fw-bold mb-0">{{ $event->name }}</h3>
                    <span class="badge-soft badge-soft-primary">{{ $event->code }}</span>
                    @if ($event->is_active)
                        <span class="badge-soft badge-soft-success">Active</span>
                    @else
                        <span class="badge-soft badge-soft-secondary">Inactive</span>
                    @endif
                </div>
                <div class="small text-secondary mt-1">
                    <i class="bi bi-geo-alt me-1"></i> {{ $event->place }} — {{ $event->address }}
                    <span class="mx-2">•</span>
                    <i class="bi bi-telephone me-1"></i> {{ $event->phone_number }}
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 ms-auto">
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

                @if ($event->qr_code_url && $activeTab !== 'overview')
                    <a href="{{ route('admin.events.show', $event) }}" class="d-inline-flex align-items-center gap-2 text-decoration-none border rounded-3 p-1 px-2 bg-light" title="Event QR">
                        <img src="{{ $event->qr_code_url }}" alt="QR {{ $event->code }}" style="width: 30px; height: 30px;">
                    </a>
                @endif
            </div>
        </div>
    </div>
</div>
