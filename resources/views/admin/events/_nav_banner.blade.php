@php
    $activeTab = $activeTab ?? 'overview';
@endphp

<div class="saas-card mb-2">
    <div class="saas-card-body py-3">
        <div class="event-header-bar">
            <div class="event-header-identity">
                <div style="min-width: 0;">
                    <h3 class="h6 fw-bold mb-0 text-truncate" title="{{ $event->name }}">{{ $event->name }}</h3>
                    <div class="d-flex align-items-center gap-1 flex-wrap mt-1">
                        <span class="badge-soft badge-soft-primary">{{ $event->code }}</span>
                        @if ($event->is_active)
                            <span class="badge-soft badge-soft-success"><i class="bi bi-check-circle-fill"></i> Active</span>
                        @else
                            <span class="badge-soft badge-soft-secondary"><i class="bi bi-pause-circle-fill"></i> Inactive</span>
                        @endif
                    </div>
                </div>
            </div>

            @include('admin.events._nav_tabs', ['activeTab' => $activeTab])
        </div>
    </div>
</div>
