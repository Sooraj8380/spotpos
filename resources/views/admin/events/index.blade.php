@extends('admin.layouts.app')

@section('title', 'Events')
@section('page-title', 'Event Management')
@section('page-subtitle', 'Create events, generate QR codes, and view orders under each event')

@section('content')
<div class="saas-card">
    <div class="saas-card-header flex-wrap gap-3">
        <div class="d-flex justify-content-between align-items-center w-100">
            <h3 class="h6 fw-bold mb-0">Events List</h3>
            <a href="{{ route('admin.events.create') }}" class="btn btn-sm btn-primary">
                <i class="bi bi-plus-lg me-1"></i> Add Event
            </a>
        </div>

        <form method="GET" action="{{ route('admin.events.index') }}" class="row g-2 align-items-center w-100">
            <div class="col-md-5">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-secondary"></i></span>
                    <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="Search event name, code, place, address, phone...">
                </div>
            </div>
            <div class="col-6 col-md-4">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" {{ $status === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="inactive" {{ $status === 'inactive' ? 'selected' : '' }}>Inactive</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('admin.events.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover table-nowrap table-sticky-actions mb-0">
            <thead>
                <tr>
                    <th>QR</th>
                    <th>Event Name</th>
                    <th>Place</th>
                    <th>Phone Number</th>
                    <th class="text-center">Products</th>
                    <th class="text-center">Orders</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($events as $event)
                    <tr>
                        <td>
                            @if ($event->qr_code_url)
                                <button
                                    type="button"
                                    class="btn p-1 border rounded-2 bg-white open-qr-preview"
                                    title="View QR Code"
                                    data-event-id="{{ $event->id }}"
                                    data-event-name="{{ $event->name }}"
                                    data-event-code="{{ $event->code }}"
                                    data-qr-url="{{ $event->qr_code_url }}"
                                    data-qr-payload="{{ $event->qr_payload }}"
                                    data-download-svg="{{ route('admin.events.qr.download', [$event, 'format' => 'svg']) }}"
                                    data-download-png="{{ route('admin.events.qr.download', [$event, 'format' => 'png']) }}"
                                    data-show-url="{{ route('admin.events.show', $event) }}"
                                >
                                    <img src="{{ $event->qr_code_url }}" alt="QR {{ $event->code }}" style="width: 34px; height: 34px; display: block;">
                                </button>
                            @else
                                <span class="text-secondary small">—</span>
                            @endif
                        </td>
                        <td>
                            <a href="{{ route('admin.events.show', $event) }}" class="fw-semibold text-decoration-none">
                                {{ $event->name }}
                            </a>
                            <span class="badge-soft badge-soft-primary ms-1">{{ $event->code }}</span>
                        </td>
                        <td>{{ $event->place }}</td>
                        <td class="font-monospace small">{{ $event->phone_number }}</td>
                        <td class="text-center">
                            <a href="{{ route('admin.events.show', $event) }}" class="badge-soft {{ $event->products_count > 0 ? 'badge-soft-primary' : 'badge-soft-secondary' }} text-decoration-none" title="View assigned stall products">
                                {{ number_format($event->in_stock_products_count ?? 0) }}/{{ number_format($event->products_count) }} In Stock
                            </a>
                        </td>
                        <td class="text-center">
                            <a href="{{ route('admin.events.orders', $event) }}" class="badge-soft badge-soft-info text-decoration-none" title="View orders for this event">
                                {{ number_format($event->orders_count) }}
                            </a>
                        </td>
                        <td>
                            @if ($event->is_active)
                                <span class="badge-soft badge-soft-success"><i class="bi bi-check-circle-fill"></i> Active</span>
                            @else
                                <span class="badge-soft badge-soft-secondary"><i class="bi bi-pause-circle-fill"></i> Inactive</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <a href="{{ route('admin.events.show', $event) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="View Event &amp; QR Code">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <a href="{{ route('admin.events.edit', $event) }}" class="btn btn-sm btn-icon btn-outline-primary" title="Edit Event">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form
                                    method="POST"
                                    action="{{ route('admin.events.toggle-active', $event) }}"
                                    class="d-inline"
                                    data-confirm="{{ $event->is_active ? "End / close event '{$event->name}'? Customers will no longer be able to place new QR orders, current handler assignments will be moved to history, and handlers with no other active events will be deactivated." : "Reopen event '{$event->name}'? Customers will be able to place QR orders again." }}"
                                    data-confirm-title="{{ $event->is_active ? 'End / Close Event' : 'Reopen Event' }}"
                                    data-confirm-btn="{{ $event->is_active ? 'End Event' : 'Reopen' }}"
                                    data-confirm-btn-class="{{ $event->is_active ? 'btn-warning' : 'btn-success' }}"
                                >
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-sm btn-icon {{ $event->is_active ? 'btn-outline-warning' : 'btn-outline-success' }}" title="{{ $event->is_active ? 'End / Close Event' : 'Reopen Event' }}">
                                        <i class="bi {{ $event->is_active ? 'bi-stop-circle' : 'bi-play-circle' }}"></i>
                                    </button>
                                </form>
                                @if ($event->hasLinkedData())
                                    <span class="d-inline-block" title="Cannot delete: event has linked orders, tokens, print jobs, or assigned stall handlers">
                                        <button type="button" class="btn btn-sm btn-icon btn-outline-danger" disabled aria-label="Cannot delete event with linked data">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </span>
                                @else
                                    <form method="POST" action="{{ route('admin.events.destroy', $event) }}" class="d-inline" data-confirm="Delete event '{{ $event->name }}'? Its generated QR code will also be removed." data-confirm-title="Delete Event" data-confirm-btn="Delete">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-icon btn-outline-danger" title="Delete Event">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center py-5 text-secondary">
                            <i class="bi bi-calendar-event fs-2 d-block mb-2 opacity-50"></i>
                            No events created yet. Click <strong>Add Event</strong> to create your first event and generate its QR code.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($events->hasPages())
        <div class="saas-card-body border-top py-3">
            {{ $events->links() }}
        </div>
    @endif
</div>

<!-- QR Code Preview Modal -->
<div class="modal fade" id="qrPreviewModal" tabindex="-1" aria-labelledby="qrPreviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title h6 fw-bold mb-0" id="qrPreviewModalLabel">Event QR Code</h5>
                    <div class="text-secondary small" id="qrPreviewCode"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center">
                <div class="p-3 bg-light rounded-3 border d-inline-block mb-3">
                    <img id="qrPreviewImage" src="" alt="Event QR Code" style="width: 220px; height: 220px;">
                </div>
                <div class="small text-secondary text-break mb-3" id="qrPreviewPayload"></div>
                <div class="d-flex justify-content-center gap-2 flex-wrap">
                    <a id="qrDownloadSvgBtn" href="#" class="btn btn-sm btn-outline-dark">
                        <i class="bi bi-download me-1"></i> SVG
                    </a>
                    <a id="qrDownloadPngBtn" href="#" class="btn btn-sm btn-primary">
                        <i class="bi bi-download me-1"></i> PNG
                    </a>
                    <a id="qrViewDetailsBtn" href="#" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-eye me-1"></i> Full Details
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const qrModalEl = document.getElementById('qrPreviewModal');
    const qrModal = qrModalEl ? new bootstrap.Modal(qrModalEl) : null;

    function openQrPreview(data) {
        if (!qrModal) return;
        document.getElementById('qrPreviewModalLabel').textContent = data.name || 'Event QR Code';
        document.getElementById('qrPreviewCode').textContent = data.code || '';
        document.getElementById('qrPreviewImage').src = data.qrUrl || '';
        document.getElementById('qrPreviewPayload').textContent = data.payload || '';
        document.getElementById('qrDownloadSvgBtn').href = data.downloadSvg || '#';
        document.getElementById('qrDownloadPngBtn').href = data.downloadPng || '#';
        document.getElementById('qrViewDetailsBtn').href = data.showUrl || '#';
        qrModal.show();
    }

    document.querySelectorAll('.open-qr-preview').forEach(function (btn) {
        btn.addEventListener('click', function () {
            openQrPreview({
                name: btn.getAttribute('data-event-name'),
                code: btn.getAttribute('data-event-code'),
                qrUrl: btn.getAttribute('data-qr-url'),
                payload: btn.getAttribute('data-qr-payload'),
                downloadSvg: btn.getAttribute('data-download-svg'),
                downloadPng: btn.getAttribute('data-download-png'),
                showUrl: btn.getAttribute('data-show-url'),
            });
        });
    });

    @if (session('created_event_id'))
        const createdQrBtn = document.querySelector('.open-qr-preview[data-event-id="{{ session('created_event_id') }}"]');
        if (createdQrBtn) {
            createdQrBtn.click();
        }
    @endif
});
</script>
@endpush
