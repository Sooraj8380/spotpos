@extends('shop.layout')

@section('title', 'Checkout - ' . ($event?->name ?? $shop['name']))

@php
    $eventQuery = $eventCode !== '' ? ['event' => $eventCode] : [];
    $menuUrl = route('shop.index', $eventQuery);
    $canOrder = ! in_array($eventStatus, ['closed', 'invalid'], true);
@endphp

@section('content')
<div class="shop-shell">
    <div class="shop-scroll-area">
    <header class="wise-topbar">
        <div class="d-flex align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <a href="{{ $menuUrl }}" class="btn btn-light border rounded-pill px-3 py-1 fw-semibold flex-shrink-0" style="font-size: 0.85rem;">
                    <i class="bi bi-arrow-left me-1"></i>Menu
                </a>
                <div class="min-w-0">
                    <h1 class="h6 fw-bold mb-0 text-truncate">Checkout</h1>
                    <div class="text-secondary text-truncate" style="font-size: 0.74rem;">
                        {{ $event ? $event->name . ' (' . $event->place . ')' : $shop['name'] }}
                    </div>
                </div>
            </div>
        </div>
    </header>

    <div class="p-3 p-md-4 pb-5">
        @if (! $canOrder)
            <div class="alert alert-danger rounded-4 border-0 shadow-sm mb-3">
                <i class="bi bi-exclamation-octagon-fill me-1"></i>
                This event QR is closed or invalid. Please return to the menu to check active stalls.
            </div>
        @elseif (! $razorpayConfigured)
            <div class="alert alert-warning rounded-4 border-0 shadow-sm mb-3">
                <i class="bi bi-shield-exclamation me-1"></i>
                Online payment gateway (Razorpay) is currently not configured. Orders cannot be placed until payment is enabled.
            </div>
        @endif

        <div id="checkoutAlert" class="alert alert-danger rounded-4 border-0 shadow-sm d-none mb-3" role="alert"></div>

        {{-- Empty Cart State --}}
        <div id="emptyCartState" class="wise-card text-center py-5 d-none">
            <div class="rounded-circle bg-light d-inline-flex align-items-center justify-content-center mb-3" style="width: 72px; height: 72px;">
                <i class="bi bi-bag fs-2 text-secondary"></i>
            </div>
            <h2 class="h5 fw-bold mb-1">Your cart is empty</h2>
            <p class="text-secondary small mb-4">Add items from the menu to proceed with online payment and get your token number.</p>
            <a href="{{ $menuUrl }}" class="btn btn-dark rounded-pill px-4 py-2 fw-semibold">
                <i class="bi bi-grid-fill me-1"></i>Browse Menu
            </a>
        </div>

        {{-- Main Checkout Grid (Mobile stacked / Desktop 2-column Wise layout) --}}
        <div id="checkoutContent" class="row g-3 g-lg-4 d-none">
            <div class="col-lg-7 d-flex flex-column gap-3">
                {{-- Order Items Card --}}
                <div class="wise-card">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h2 class="h6 fw-bold mb-0">
                            <i class="bi bi-bag-check-fill text-success me-2"></i>Your Items
                        </h2>
                        <a href="{{ $menuUrl }}" class="small fw-semibold text-decoration-none" style="color: var(--shop-primary);">
                            + Add more
                        </a>
                    </div>
                    <div id="checkoutItemsList" class="d-flex flex-column gap-3"></div>
                </div>

                {{-- Customer Details Card --}}
                <div class="wise-card">
                    <h2 class="h6 fw-bold mb-1">
                        <i class="bi bi-person-lines-fill text-success me-2"></i>Customer Details
                    </h2>
                    <p class="text-secondary small mb-3">We use your name &amp; phone number to issue your token and notify you when ready.</p>

                    <form id="checkoutForm" autocomplete="off" novalidate>
                        <div class="mb-3">
                            <label for="customerName" class="form-label small fw-semibold">
                                Full Name <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                id="customerName"
                                name="customer_name"
                                class="form-control wise-input"
                                placeholder="Enter your name"
                                autocomplete="off"
                                minlength="2"
                                maxlength="50"
                                required
                            >
                            <div class="invalid-feedback">Please enter your name (2 to 50 characters).</div>
                        </div>

                        <div>
                            <label for="customerMobile" class="form-label small fw-semibold">
                                Phone Number <span class="text-danger">*</span>
                            </label>
                            <input
                                type="tel"
                                id="customerMobile"
                                name="customer_mobile"
                                inputmode="numeric"
                                pattern="[0-9]{10,12}"
                                class="form-control wise-input"
                                placeholder="e.g. 9876543210"
                                autocomplete="off"
                                minlength="10"
                                maxlength="12"
                                required
                            >
                            <div class="invalid-feedback">Please enter a valid 10 to 12 digit phone number (digits only).</div>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Right Column: Bill Summary & Razorpay Pay --}}
            <div class="col-lg-5">
                <div class="wise-card position-sticky" style="top: 76px;">
                    <h2 class="h6 fw-bold mb-3">
                        <i class="bi bi-receipt-cutoff text-success me-2"></i>Bill Summary
                    </h2>

                    <div class="d-flex flex-column gap-2 small mb-3">
                        <div class="d-flex justify-content-between">
                            <span class="text-secondary">Item Subtotal (<span id="summaryItemCount">0</span>)</span>
                            <span class="fw-semibold tabular-nums" id="summarySubtotal">{{ $shop['currency'] }}0.00</span>
                        </div>
                        <div class="d-flex justify-content-between text-success d-none" id="summaryDiscountRow">
                            <span>Discount</span>
                            <span class="fw-semibold tabular-nums" id="summaryDiscount">-{{ $shop['currency'] }}0.00</span>
                        </div>
                        <div class="d-flex justify-content-between d-none" id="summaryGstRow">
                            <span class="text-secondary">GST / Taxes</span>
                            <span class="fw-semibold tabular-nums" id="summaryGst">{{ $shop['currency'] }}0.00</span>
                        </div>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold fs-6">Total Payable</span>
                            <span class="fw-bolder fs-5 tabular-nums" id="summaryGrandTotal">{{ $shop['currency'] }}0.00</span>
                        </div>
                    </div>

                    <button
                        type="button"
                        id="payNowBtn"
                        class="wise-pay-btn"
                        {{ (! $canOrder || ! $razorpayConfigured) ? 'disabled' : '' }}
                    >
                        <i class="bi bi-shield-lock-fill"></i>
                        <span id="payNowBtnLabel">
                            Pay {{ $shop['currency'] }}0.00 with Razorpay
                        </span>
                    </button>

                    <div class="text-center mt-3">
                        <div class="small text-secondary d-flex align-items-center justify-content-center gap-2 flex-wrap">
                            <span><i class="bi bi-upi"></i> UPI</span>
                            <span>•</span>
                            <span><i class="bi bi-credit-card"></i> Cards</span>
                            <span>•</span>
                            <span><i class="bi bi-bank"></i> NetBanking</span>
                        </div>
                        <div class="text-secondary mt-1" style="font-size: 0.72rem;">
                            Your collection token is generated and sent to the stall counter immediately after payment succeeds.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </div>
</div>

{{-- Payment Verification Overlay --}}
<div id="verifyingOverlay" class="position-fixed top-0 start-0 w-100 h-100 bg-dark bg-opacity-75 d-none align-items-center justify-content-center p-4" style="z-index: 2000;">
    <div class="bg-white rounded-4 p-4 text-center shadow-lg" style="max-width: 340px; width: 100%;">
        <div class="spinner-border text-success mb-3" role="status"></div>
        <h3 class="h6 fw-bold mb-1" id="verifyingTitle">Verifying your payment...</h3>
        <p class="small text-secondary mb-0" id="verifyingText">Please wait while we confirm with Razorpay and generate your token number.</p>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const EVENT_CODE = @json($eventCode);
    const CAN_ORDER = @json($canOrder);
    const CURRENCY = @json($shop['currency']);
    const SHOP_NAME = @json($event?->name ?? $shop['name']);
    const FALLBACK_RZP_KEY = @json($razorpayKeyId);
    const RAZORPAY_CONFIGURED = @json($razorpayConfigured);
    const PRODUCTS = @json($products);
    const CREATE_ORDER_URL = @json(url('/api/v1/orders'));
    const VERIFY_PAYMENT_URL = @json(url('/api/v1/payments/razorpay/verify'));
    const ORDER_SHOW_BASE = @json(url('/shop/orders'));

    const productsById = {};
    PRODUCTS.forEach((p) => {
        productsById[String(p.id)] = p;
    });

    const emptyState = document.getElementById('emptyCartState');
    const checkoutContent = document.getElementById('checkoutContent');
    const itemsListEl = document.getElementById('checkoutItemsList');
    const alertBox = document.getElementById('checkoutAlert');
    const payNowBtn = document.getElementById('payNowBtn');
    const payNowBtnLabel = document.getElementById('payNowBtnLabel');
    const verifyingOverlay = document.getElementById('verifyingOverlay');

    const nameInput = document.getElementById('customerName');
    const mobileInput = document.getElementById('customerMobile');

    // Keep track of an unpaid created order & idempotency key so dismissing Razorpay modal allows retrying cleanly
    let pendingOrderSession = null;
    let checkoutIdempotencyKey = generateIdempotencyKey();

    function generateIdempotencyKey() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        return 'rzp_' + Date.now() + '_' + Math.random().toString(36).slice(2, 12);
    }

    function showError(msg) {
        alertBox.textContent = msg;
        alertBox.classList.remove('d-none');
        alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function hideError() {
        alertBox.classList.add('d-none');
        alertBox.textContent = '';
    }

    function setVerifying(show, title, text) {
        verifyingOverlay.classList.toggle('d-none', !show);
        verifyingOverlay.classList.toggle('d-flex', show);
        if (title) {
            document.getElementById('verifyingTitle').textContent = title;
        }
        if (text) {
            document.getElementById('verifyingText').textContent = text;
        }
    }

    function renderCheckout() {
        const cart = SpotShop.readCart(EVENT_CODE);
        const removedNames = [];
        let cartChanged = false;

        Object.keys(cart).forEach((pid) => {
            const p = productsById[String(pid)];
            if (!p || !p.available_for_ordering) {
                if (p && p.name) {
                    removedNames.push(p.name);
                }
                delete cart[pid];
                cartChanged = true;
            }
        });

        if (cartChanged) {
            SpotShop.writeCart(EVENT_CODE, cart);
            pendingOrderSession = null;
            checkoutIdempotencyKey = generateIdempotencyKey();
            if (removedNames.length > 0) {
                showError(`Unavailable / out-of-stock item(s) removed from your cart: ${removedNames.join(', ')}.`);
            }
        }

        const summary = SpotShop.calculateCartSummary(cart, productsById);

        if (summary.items.length === 0) {
            emptyState.classList.remove('d-none');
            checkoutContent.classList.add('d-none');
            return;
        }

        emptyState.classList.add('d-none');
        checkoutContent.classList.remove('d-none');

        itemsListEl.innerHTML = summary.items.map((row) => {
            const p = row.product;
            const thumb = p.image_url
                ? `<img src="${SpotShop.escapeHtml(p.image_url)}" alt="${SpotShop.escapeHtml(p.name)}" class="rounded-3 border object-fit-cover flex-shrink-0" style="width: 54px; height: 54px;">`
                : `<div class="rounded-3 border bg-light d-flex align-items-center justify-content-center flex-shrink-0 text-secondary" style="width: 54px; height: 54px;"><i class="bi bi-cup-hot"></i></div>`;

            return `
                <div class="d-flex align-items-start gap-2 gap-sm-3 pb-3 border-bottom">
                    ${thumb}
                    <div class="flex-grow-1 min-w-0">
                        <div class="d-flex align-items-start justify-content-between gap-2 mb-1">
                            <div class="fw-bold text-break" style="font-size: 0.92rem; line-height: 1.3;">${SpotShop.escapeHtml(p.name)}</div>
                            <div class="fw-bold tabular-nums text-end flex-shrink-0" style="font-size: 0.92rem;">
                                ${SpotShop.formatMoney(row.line_total, CURRENCY)}
                            </div>
                        </div>
                        <div class="d-flex align-items-center justify-content-between gap-2 mt-1">
                            <div class="text-secondary tabular-nums" style="font-size: 0.78rem;">
                                ${SpotShop.formatMoney(p.price, CURRENCY)} &times; ${row.quantity}
                                ${p.gst_percentage > 0 ? ` • +${p.gst_percentage}% GST` : ''}
                            </div>
                            <div class="shop-stepper flex-shrink-0" style="height: 32px;">
                                <button type="button" class="shop-stepper-btn js-co-dec" data-id="${p.id}" style="width: 28px; height: 28px;">&minus;</button>
                                <span class="shop-stepper-qty tabular-nums" style="min-width: 20px; font-size: 0.84rem;">${row.quantity}</span>
                                <button type="button" class="shop-stepper-btn js-co-inc" data-id="${p.id}" style="width: 28px; height: 28px;">+</button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
        }).join('');

        document.getElementById('summaryItemCount').textContent = summary.total_products === 1 ? '1 item' : `${summary.total_products} items`;
        document.getElementById('summarySubtotal').textContent = SpotShop.formatMoney(summary.subtotal, CURRENCY);

        const discRow = document.getElementById('summaryDiscountRow');
        discRow.classList.toggle('d-none', summary.discount_amount <= 0);
        document.getElementById('summaryDiscount').textContent = `-${SpotShop.formatMoney(summary.discount_amount, CURRENCY)}`;

        const gstRow = document.getElementById('summaryGstRow');
        gstRow.classList.toggle('d-none', summary.gst_amount <= 0);
        document.getElementById('summaryGst').textContent = SpotShop.formatMoney(summary.gst_amount, CURRENCY);

        const formattedTotal = SpotShop.formatMoney(summary.total_amount, CURRENCY);
        document.getElementById('summaryGrandTotal').textContent = formattedTotal;
        if (pendingOrderSession) {
            payNowBtnLabel.textContent = `Retry Razorpay Payment (${formattedTotal})`;
        } else {
            payNowBtnLabel.textContent = `Pay ${formattedTotal} with Razorpay`;
        }
    }

    itemsListEl.addEventListener('click', function (e) {
        const inc = e.target.closest('.js-co-inc');
        const dec = e.target.closest('.js-co-dec');
        const btn = inc || dec;
        if (!btn) {
            return;
        }

        const pid = String(btn.dataset.id);
        const cart = SpotShop.readCart(EVENT_CODE);
        const cur = Math.max(0, parseInt(cart[pid] || 0, 10) || 0);
        SpotShop.setItemQuantity(EVENT_CODE, pid, dec ? cur - 1 : cur + 1);
        pendingOrderSession = null;
        checkoutIdempotencyKey = generateIdempotencyKey();
        renderCheckout();
    });

    function validateInputs() {
        let valid = true;
        const name = nameInput.value.trim();
        const mobile = mobileInput.value.replace(/\D/g, '');
        mobileInput.value = mobile;

        if (name.length < 2 || name.length > 50) {
            nameInput.classList.add('is-invalid');
            valid = false;
        } else {
            nameInput.classList.remove('is-invalid');
        }

        if (!/^[0-9]{10,12}$/.test(mobile)) {
            mobileInput.classList.add('is-invalid');
            valid = false;
        } else {
            mobileInput.classList.remove('is-invalid');
        }

        return valid;
    }

    nameInput.addEventListener('input', () => {
        if (nameInput.value.length > 50) {
            nameInput.value = nameInput.value.slice(0, 50);
        }
        nameInput.classList.remove('is-invalid');
        pendingOrderSession = null;
        checkoutIdempotencyKey = generateIdempotencyKey();
    });

    mobileInput.addEventListener('input', () => {
        const digitsOnly = mobileInput.value.replace(/\D/g, '').slice(0, 12);
        if (mobileInput.value !== digitsOnly) {
            mobileInput.value = digitsOnly;
        }
        mobileInput.classList.remove('is-invalid');
        pendingOrderSession = null;
        checkoutIdempotencyKey = generateIdempotencyKey();
    });

    function openRazorpayCheckout(session) {
        if (typeof window.Razorpay !== 'function') {
            showError('Razorpay checkout script failed to load. Please check your internet connection and try again.');
            payNowBtn.disabled = false;
            return;
        }

        const rzpKey = (session.razorpay && session.razorpay.key_id) || FALLBACK_RZP_KEY;
        const rzpOrderId = (session.payment && session.payment.razorpay_order_id) || (session.razorpay && session.razorpay.order_id);

        if (!rzpKey || !rzpOrderId) {
            showError(session.gateway_warning || 'Unable to initialize online payment. Please try again.');
            payNowBtn.disabled = false;
            return;
        }

        const options = {
            key: rzpKey,
            amount: session.razorpay.amount,
            currency: session.razorpay.currency || 'INR',
            name: (session.razorpay && session.razorpay.shop_name) || SHOP_NAME,
            description: `Order ${session.order.order_number}`,
            order_id: rzpOrderId,
            notes: {
                order_number: session.order.order_number,
                event_code: EVENT_CODE || 'general',
            },
            prefill: {
                name: nameInput.value.trim(),
                contact: mobileInput.value.replace(/\s+/g, '').trim(),
            },
            theme: {
                color: '#0f766e',
            },
            modal: {
                ondismiss: function () {
                    payNowBtn.disabled = false;
                    renderCheckout();
                    showError('Payment window closed before completion. Complete payment to generate your order token.');
                },
            },
            handler: async function (response) {
                setVerifying(true);
                try {
                    const verifyRes = await fetch(VERIFY_PAYMENT_URL, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({
                            razorpay_order_id: response.razorpay_order_id,
                            razorpay_payment_id: response.razorpay_payment_id,
                            razorpay_signature: response.razorpay_signature,
                            tracking_token: session.tracking_token,
                        }),
                    });

                    const verifyData = await verifyRes.json();
                    if (verifyRes.status === 503 && verifyData.pending_verification) {
                        const fallbackParams = new URLSearchParams({
                            token: session.tracking_token,
                            new: '1',
                        });
                        if (EVENT_CODE) {
                            fallbackParams.set('event', EVENT_CODE);
                        }
                        SpotShop.clearCart(EVENT_CODE);
                        pendingOrderSession = null;
                        window.location.href = `${ORDER_SHOW_BASE}/${encodeURIComponent(session.order.order_number)}?${fallbackParams.toString()}`;
                        return;
                    }

                    if (!verifyRes.ok) {
                        throw new Error(verifyData.message || 'Payment verification failed.');
                    }

                    const verifiedOrder = verifyData.data && verifyData.data.order ? verifyData.data.order : session.order;
                    const trackingToken = (verifyData.data && verifyData.data.tracking_token) || session.tracking_token;

                    SpotShop.clearCart(EVENT_CODE);
                    pendingOrderSession = null;

                    const redirectParams = new URLSearchParams({
                        token: trackingToken,
                        new: '1',
                    });
                    if (EVENT_CODE) {
                        redirectParams.set('event', EVENT_CODE);
                    }

                    window.location.href = `${ORDER_SHOW_BASE}/${encodeURIComponent(verifiedOrder.order_number)}?${redirectParams.toString()}`;
                } catch (err) {
                    setVerifying(false);
                    payNowBtn.disabled = false;
                    showError(err.message || 'Unable to verify payment. Please contact the counter.');
                }
            },
        };

        const rzp = new window.Razorpay(options);
        rzp.on('payment.failed', function (resp) {
            payNowBtn.disabled = false;
            const reason = resp && resp.error && resp.error.description ? resp.error.description : 'Payment failed.';
            showError(`Razorpay payment failed: ${reason}`);
        });
        rzp.open();
    }

    payNowBtn.addEventListener('click', async function () {
        if (!CAN_ORDER || !RAZORPAY_CONFIGURED) {
            return;
        }
        hideError();
        if (!validateInputs()) {
            return;
        }

        const cart = SpotShop.readCart(EVENT_CODE);
        const summary = SpotShop.calculateCartSummary(cart, productsById);
        if (summary.items.length === 0) {
            renderCheckout();
            return;
        }

        const customerName = nameInput.value.trim();
        const customerMobile = mobileInput.value.replace(/\s+/g, '').trim();

        payNowBtn.disabled = true;

        if (pendingOrderSession && pendingOrderSession.payment && pendingOrderSession.payment.razorpay_order_id) {
            openRazorpayCheckout(pendingOrderSession);
            return;
        }

        payNowBtnLabel.textContent = 'Creating order...';

        try {
            const response = await fetch(CREATE_ORDER_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    event_code: EVENT_CODE || null,
                    customer_name: customerName,
                    customer_mobile: customerMobile,
                    idempotency_key: checkoutIdempotencyKey,
                    items: summary.items.map((row) => ({
                        product_id: row.product.id,
                        quantity: row.quantity,
                    })),
                }),
            });

            const payload = await response.json();
            if (!response.ok) {
                if (payload.errors) {
                    const firstErr = Object.values(payload.errors).flat()[0];
                    throw new Error(firstErr || payload.message || 'Could not create order.');
                }
                throw new Error(payload.message || 'Could not create order.');
            }

            const data = payload.data || {};

            if (!data.payment || !data.payment.razorpay_order_id) {
                throw new Error(data.message || 'Razorpay payment gateway could not be initialized. Please try again.');
            }

            pendingOrderSession = data;
            openRazorpayCheckout(data);
        } catch (err) {
            payNowBtn.disabled = false;
            renderCheckout();
            showError(err.message || 'Unable to place order. Please try again.');
        }
    });

    renderCheckout();
});
</script>
@endpush
