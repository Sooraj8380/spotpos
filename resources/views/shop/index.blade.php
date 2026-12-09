@extends('shop.layout')

@section('title', ($event?->name ?? $shop['name']) . ' - Menu')

@php
    $eventQuery = $eventCode !== '' ? ['event' => $eventCode] : [];
    $checkoutUrl = route('shop.checkout', $eventQuery);
    $canOrder = ! in_array($eventStatus, ['closed', 'invalid'], true);
    $bannerTitle = $event ? $event->name : $shop['name'];
    $bannerSubtitle = $event
        ? trim($event->place . ($event->address ? ' • ' . $event->address : ''))
        : ($shop['address'] ?: 'Scan, order & collect with instant token');
    $detailsText = $event?->details ?: ($event ? null : $shop['address']);
    $contactNumber = $event?->phone_number ?: $shop['contact'];
@endphp

@section('content')
<div class="shop-shell">
    <div class="shop-scroll-area">
    {{-- Top Image Banner --}}
    <header class="shop-banner">
        <picture class="shop-banner-media">
            @if (! empty($shop['banner_web_url']) && $shop['banner_web_url'] !== $shop['banner_url'])
                <source media="(min-width: 768px)" srcset="{{ $shop['banner_web_url'] }}">
            @endif
            <img
                src="{{ $shop['banner_url'] }}"
                alt="{{ $bannerTitle }}"
                class="shop-banner-img"
            >
        </picture>
        <div class="shop-banner-overlay">
            <div class="shop-banner-topbar">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    @if (! empty($shop['logo_url']))
                        <img src="{{ $shop['logo_url'] }}" alt="{{ $shop['name'] }}" class="shop-logo-avatar">
                    @endif
                    @if ($eventStatus === 'active')
                        <span class="shop-pill-badge">
                            <span class="rounded-circle bg-success d-inline-block" style="width: 8px; height: 8px;"></span>
                            Live Stall • {{ $event->place }}
                        </span>
                    @elseif ($eventStatus === 'closed')
                        <span class="shop-pill-badge bg-danger bg-opacity-75">
                            <i class="bi bi-lock-fill"></i> Event Closed
                        </span>
                    @elseif ($eventStatus === 'invalid')
                        <span class="shop-pill-badge bg-warning text-dark">
                            <i class="bi bi-exclamation-triangle-fill"></i> Invalid QR
                        </span>
                    @else
                        <span class="shop-pill-badge">
                            <i class="bi bi-qr-code-scan"></i> QR Menu
                        </span>
                    @endif
                </div>
            </div>

            <div>
                <h1 class="shop-banner-title">{{ $bannerTitle }}</h1>
                @if ($bannerSubtitle)
                    <p class="shop-banner-subtitle">{{ $bannerSubtitle }}</p>
                @endif
            </div>
        </div>
    </header>

    {{-- Store / Event Info Strip --}}
    <section class="shop-sheet-intro">
        @if ($eventStatus === 'closed')
            <div class="alert alert-danger border-0 rounded-3 py-2 px-3 mb-2 small">
                <i class="bi bi-exclamation-octagon-fill me-1"></i>
                <strong>This event is closed.</strong> Ordering is currently paused for {{ $event->name }}.
            </div>
        @elseif ($eventStatus === 'invalid')
            <div class="alert alert-warning border-0 rounded-3 py-2 px-3 mb-2 small">
                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                <strong>Event QR code not found.</strong> Please scan an active stall QR code or
                <a href="{{ route('shop.index') }}" class="alert-link">browse general menu</a>.
            </div>
        @endif

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="small text-secondary" style="line-height: 1.4;">
                @if ($detailsText)
                    <span>{{ $detailsText }}</span>
                @else
                    <span>Freshly prepared on order • Pay online &amp; get your token number</span>
                @endif
            </div>
            @if ($contactNumber)
                <a href="tel:{{ preg_replace('/\s+/', '', $contactNumber) }}" class="btn btn-sm btn-light border rounded-pill px-3 py-1 fw-semibold flex-shrink-0" style="font-size: 0.78rem;">
                    <i class="bi bi-telephone-fill text-success me-1"></i>{{ $contactNumber }}
                </a>
            @endif
        </div>
    </section>

    {{-- Sticky Search & Availability Filter --}}
    <div class="shop-search-wrap">
        <div class="d-flex align-items-center gap-2">
            <div class="position-relative flex-grow-1">
                <i class="bi bi-search shop-search-icon" style="left: 12px;"></i>
                <input
                    type="search"
                    id="productSearchInput"
                    class="form-control shop-search-input"
                    placeholder="Search items..."
                    autocomplete="off"
                >
            </div>
            <button
                type="button"
                id="inStockToggleBtn"
                class="btn btn-light border rounded-3 fw-semibold flex-shrink-0"
                style="height: 42px; font-size: 0.8rem;"
                aria-pressed="false"
            >
                In Stock
            </button>
        </div>
    </div>

    {{-- Product List --}}
    <main class="shop-product-list flex-grow-1" id="productList">
        @forelse ($products as $product)
            @php
                $isAvailable = $product['available_for_ordering'] && $canOrder;
                $hasDiscount = $product['discount_percentage'] > 0;
                $unit = $product['unit_pricing'];
                $displayPrice = $hasDiscount ? $unit['taxable_amount'] : $product['price'];
            @endphp
            <article
                class="shop-product-row {{ ! $product['available_for_ordering'] ? 'is-out-of-stock' : '' }}"
                data-product-id="{{ $product['id'] }}"
                data-product-name="{{ strtolower($product['name'] . ' ' . ($product['description'] ?? '')) }}"
                data-available="{{ $product['available_for_ordering'] ? '1' : '0' }}"
            >
                @if ($product['image_url'])
                    <img
                        src="{{ $product['image_url'] }}"
                        alt="{{ $product['name'] }}"
                        class="shop-product-thumb"
                        loading="lazy"
                    >
                @else
                    <div class="shop-product-thumb-placeholder" aria-hidden="true">
                        <i class="bi bi-cup-hot"></i>
                    </div>
                @endif

                <div class="shop-product-info">
                    <h2 class="shop-product-title">{{ $product['name'] }}</h2>
                    @if (! empty($product['description']))
                        <p class="shop-product-desc">{{ $product['description'] }}</p>
                    @endif

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="shop-product-price tabular-nums">
                            {{ $shop['currency'] }}{{ number_format($displayPrice, 2) }}
                        </span>

                        @if ($hasDiscount)
                            <span class="shop-product-mrp tabular-nums">
                                {{ $shop['currency'] }}{{ number_format($product['price'], 2) }}
                            </span>
                            <span class="badge bg-success-subtle text-success rounded-pill" style="font-size: 0.68rem;">
                                {{ rtrim(rtrim(number_format($product['discount_percentage'], 2), '0'), '.') }}% OFF
                            </span>
                        @endif

                        @if ($product['gst_percentage'] > 0)
                            <span class="text-secondary" style="font-size: 0.7rem;">
                                +{{ rtrim(rtrim(number_format($product['gst_percentage'], 2), '0'), '.') }}% GST
                            </span>
                        @endif
                    </div>

                    @if (! $product['available_for_ordering'])
                        <span class="badge bg-secondary-subtle text-secondary mt-1" style="font-size: 0.7rem;">
                            Out of Stock
                        </span>
                    @endif
                </div>

                <div class="product-action-slot" data-product-id="{{ $product['id'] }}">
                    @if ($isAvailable)
                        <button
                            type="button"
                            class="shop-add-btn js-add-btn"
                            data-product-id="{{ $product['id'] }}"
                            aria-label="Add {{ $product['name'] }}"
                        >
                            <i class="bi bi-plus-lg"></i>
                        </button>
                    @else
                        <button type="button" class="shop-add-btn" disabled title="Unavailable">
                            <i class="bi bi-slash-circle text-secondary"></i>
                        </button>
                    @endif
                </div>
            </article>
        @empty
            <div class="text-center py-5 px-4 text-secondary">
                <i class="bi bi-bag-x fs-1 d-block mb-2 opacity-50"></i>
                <div class="fw-semibold text-dark">No menu items available right now</div>
                <div class="small mt-1">Please check back shortly or contact the stall counter.</div>
            </div>
        @endforelse
    </main>

    <div id="emptySearchState" class="text-center py-5 px-4 text-secondary d-none bg-white flex-grow-1">
        <i class="bi bi-search fs-2 d-block mb-2 opacity-50"></i>
        <div class="fw-semibold text-dark">No matching items found</div>
        <div class="small mt-1">Try a different keyword or clear the filter.</div>
    </div>
    </div>

    {{-- Fixed Bottom Cart Bar inside the card --}}
    <div class="shop-bottom-cart-wrap">
        <div class="shop-bottom-cart-bar" id="bottomCartBar">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <div class="rounded-3 bg-white bg-opacity-10 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 38px; height: 38px;">
                    <i class="bi bi-bag-fill fs-5"></i>
                </div>
                <div class="min-w-0">
                    <div class="fw-bold tabular-nums text-truncate" style="font-size: 0.92rem;" id="bottomCartSummary">
                        0 items • {{ $shop['currency'] }}0.00
                    </div>
                    <div class="text-white-50 text-truncate" style="font-size: 0.72rem;" id="bottomCartSubtext">
                        Tap + to add items to your cart
                    </div>
                </div>
            </div>

            <a
                href="{{ $checkoutUrl }}"
                class="shop-bottom-cart-cta is-disabled"
                id="bottomCheckoutBtn"
                aria-disabled="true"
            >
                <span>Cart &amp; Pay</span>
                <i class="bi bi-arrow-right"></i>
            </a>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const EVENT_CODE = @json($eventCode);
    const CAN_ORDER = @json($canOrder);
    const CURRENCY = @json($shop['currency']);
    const PRODUCTS = @json($products);

    const productsById = {};
    PRODUCTS.forEach((p) => {
        productsById[String(p.id)] = p;
    });

    function renderProductButtons(cart) {
        document.querySelectorAll('.product-action-slot').forEach((slot) => {
            const productId = String(slot.dataset.productId || '');
            const product = productsById[productId];
            if (!product || !product.available_for_ordering || !CAN_ORDER) {
                return;
            }

            const qty = Math.max(0, parseInt(cart[productId] || 0, 10) || 0);
            if (qty <= 0) {
                slot.innerHTML = `
                    <button type="button" class="shop-add-btn js-add-btn" data-product-id="${SpotShop.escapeHtml(productId)}" aria-label="Add ${SpotShop.escapeHtml(product.name)}">
                        <i class="bi bi-plus-lg"></i>
                    </button>
                `;
            } else {
                slot.innerHTML = `
                    <div class="shop-stepper">
                        <button type="button" class="shop-stepper-btn js-dec-btn" data-product-id="${SpotShop.escapeHtml(productId)}" aria-label="Decrease quantity">&minus;</button>
                        <span class="shop-stepper-qty tabular-nums">${qty}</span>
                        <button type="button" class="shop-stepper-btn js-inc-btn" data-product-id="${SpotShop.escapeHtml(productId)}" aria-label="Increase quantity">+</button>
                    </div>
                `;
            }
        });
    }

    function renderBottomCart(cart) {
        const summary = SpotShop.calculateCartSummary(cart, productsById);
        const bar = document.getElementById('bottomCartBar');
        const summaryEl = document.getElementById('bottomCartSummary');
        const subtextEl = document.getElementById('bottomCartSubtext');
        const checkoutBtn = document.getElementById('bottomCheckoutBtn');

        const itemLabel = summary.total_products === 1 ? '1 item' : `${summary.total_products} items`;
        summaryEl.textContent = `${itemLabel} • ${SpotShop.formatMoney(summary.total_amount, CURRENCY)}`;

        if (summary.total_products > 0 && CAN_ORDER) {
            bar.classList.add('has-items');
            subtextEl.textContent = summary.gst_amount > 0 ? 'Includes GST & discounts' : 'Ready for checkout';
            checkoutBtn.classList.remove('is-disabled');
            checkoutBtn.setAttribute('aria-disabled', 'false');
        } else {
            bar.classList.remove('has-items');
            subtextEl.textContent = CAN_ORDER ? 'Tap + to add items to your cart' : 'Ordering unavailable for this event';
            checkoutBtn.classList.add('is-disabled');
            checkoutBtn.setAttribute('aria-disabled', 'true');
        }
    }

    function syncAll() {
        const cart = SpotShop.readCart(EVENT_CODE);
        // Prune unavailable/deleted products from cart silently
        let changed = false;
        Object.keys(cart).forEach((pid) => {
            const p = productsById[String(pid)];
            if (!p || !p.available_for_ordering) {
                delete cart[pid];
                changed = true;
            }
        });
        if (changed) {
            SpotShop.writeCart(EVENT_CODE, cart);
        }

        renderProductButtons(cart);
        renderBottomCart(cart);
    }

    document.getElementById('productList').addEventListener('click', function (e) {
        if (!CAN_ORDER) {
            return;
        }
        const addBtn = e.target.closest('.js-add-btn');
        const incBtn = e.target.closest('.js-inc-btn');
        const decBtn = e.target.closest('.js-dec-btn');
        const btn = addBtn || incBtn || decBtn;
        if (!btn) {
            return;
        }

        const productId = String(btn.dataset.productId || '');
        const cart = SpotShop.readCart(EVENT_CODE);
        const currentQty = Math.max(0, parseInt(cart[productId] || 0, 10) || 0);

        const nextQty = decBtn ? currentQty - 1 : currentQty + 1;
        SpotShop.setItemQuantity(EVENT_CODE, productId, nextQty);
        syncAll();
    });

    // Search & In-Stock filter
    const searchInput = document.getElementById('productSearchInput');
    const inStockToggle = document.getElementById('inStockToggleBtn');
    const emptyState = document.getElementById('emptySearchState');
    let onlyInStock = false;

    function applyFilter() {
        const query = (searchInput.value || '').trim().toLowerCase();
        const rows = document.querySelectorAll('.shop-product-row');
        let visibleCount = 0;

        rows.forEach((row) => {
            const nameMatch = !query || (row.dataset.productName || '').includes(query);
            const stockMatch = !onlyInStock || row.dataset.available === '1';
            const show = nameMatch && stockMatch;
            row.classList.toggle('d-none', !show);
            if (show) {
                visibleCount++;
            }
        });

        if (emptyState) {
            emptyState.classList.toggle('d-none', rows.length === 0 || visibleCount > 0);
        }
    }

    searchInput.addEventListener('input', applyFilter);
    inStockToggle.addEventListener('click', function () {
        onlyInStock = !onlyInStock;
        inStockToggle.setAttribute('aria-pressed', onlyInStock ? 'true' : 'false');
        inStockToggle.classList.toggle('btn-dark', onlyInStock);
        inStockToggle.classList.toggle('btn-light', !onlyInStock);
        applyFilter();
    });

    syncAll();
});
</script>
@endpush
