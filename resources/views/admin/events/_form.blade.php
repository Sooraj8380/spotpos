@php
    $isEdit = $event->exists;
    $rawOldProductIds = old('product_ids', $selectedProductIds ?? []);
    $checkedProductIds = array_map('intval', is_array($rawOldProductIds) ? $rawOldProductIds : []);
    $rawOldStatuses = old('product_stock_statuses', $productStockStatuses ?? []);
    $statusMap = is_array($rawOldStatuses) ? $rawOldStatuses : [];
@endphp

<div class="row g-2">
    <div class="col-lg-5">
        <div class="saas-card h-100">
            <div class="saas-card-header">
                <div>
                    <h3 class="h6 fw-bold mb-0">{{ $cardTitle ?? ($isEdit ? 'Edit Event Details' : 'Event Details') }}</h3>
                    @if (! $isEdit)
                        <div class="text-secondary" style="font-size: 0.76rem;">A unique QR code will be generated automatically upon creation.</div>
                    @endif
                </div>
                @if ($isEdit)
                    <span class="badge-soft badge-soft-primary">{{ $event->code }}</span>
                @endif
            </div>

            <div class="saas-card-body">
                <div class="row g-3">
                    <div class="col-12">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="event_name" class="form-label fw-medium small mb-0">Event Name <span class="text-danger">*</span></label>
                            <span class="small text-secondary event-char-count" data-for="event_name" data-max="80">0 / 80</span>
                        </div>
                        <input
                            type="text"
                            id="event_name"
                            name="name"
                            maxlength="80"
                            value="{{ old('name', $event->name) }}"
                            class="form-control @error('name') is-invalid @enderror"
                            placeholder="e.g. Summer Food Carnival"
                            required
                        >
                        @error('name')
                            <div class="invalid-feedback d-block server-invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="invalid-feedback d-none client-invalid-feedback"></div>
                    </div>

                    <div class="col-12">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="event_place" class="form-label fw-medium small mb-0">Place <span class="text-danger">*</span></label>
                            <span class="small text-secondary event-char-count" data-for="event_place" data-max="150">0 / 150</span>
                        </div>
                        <input
                            type="text"
                            id="event_place"
                            name="place"
                            maxlength="150"
                            value="{{ old('place', $event->place) }}"
                            class="form-control @error('place') is-invalid @enderror"
                            placeholder="e.g. Central Exhibition Ground"
                            required
                        >
                        @error('place')
                            <div class="invalid-feedback d-block server-invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="invalid-feedback d-none client-invalid-feedback"></div>
                    </div>

                    <div class="col-12">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="event_address" class="form-label fw-medium small mb-0">Address <span class="text-danger">*</span></label>
                            <span class="small text-secondary event-char-count" data-for="event_address" data-max="150">0 / 150</span>
                        </div>
                        <input
                            type="text"
                            id="event_address"
                            name="address"
                            maxlength="150"
                            value="{{ old('address', $event->address) }}"
                            class="form-control @error('address') is-invalid @enderror"
                            placeholder="Full street / venue address"
                            required
                        >
                        @error('address')
                            <div class="invalid-feedback d-block server-invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="invalid-feedback d-none client-invalid-feedback"></div>
                    </div>

                    <div class="col-12">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="event_phone_number" class="form-label fw-medium small mb-0">Phone Number <span class="text-danger">*</span></label>
                            <span class="small text-secondary">10–12 digits</span>
                        </div>
                        <input
                            type="text"
                            id="event_phone_number"
                            name="phone_number"
                            inputmode="numeric"
                            pattern="[0-9]{10,12}"
                            minlength="10"
                            maxlength="12"
                            value="{{ old('phone_number', $event->phone_number) }}"
                            class="form-control event-phone-input @error('phone_number') is-invalid @enderror"
                            placeholder="10 to 12 digits only"
                            required
                        >
                        @error('phone_number')
                            <div class="invalid-feedback d-block server-invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="invalid-feedback d-none client-invalid-feedback"></div>
                    </div>

                    <div class="col-12">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="event_details" class="form-label fw-medium small mb-0">Details</label>
                            <span class="small text-secondary event-char-count" data-for="event_details" data-max="150">0 / 150</span>
                        </div>
                        <textarea
                            id="event_details"
                            name="details"
                            rows="3"
                            maxlength="150"
                            class="form-control @error('details') is-invalid @enderror"
                            placeholder="Event notes, stall location, or instructions..."
                        >{{ old('details', $event->details) }}</textarea>
                        @error('details')
                            <div class="invalid-feedback d-block server-invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="invalid-feedback d-none client-invalid-feedback"></div>
                    </div>

                    <div class="col-12">
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check form-switch">
                            <input
                                class="form-check-input"
                                type="checkbox"
                                id="event_is_active"
                                name="is_active"
                                value="1"
                                {{ old('is_active', $event->is_active ?? true) ? 'checked' : '' }}
                            >
                            <label class="form-check-label small fw-medium" for="event_is_active">Event is Active (accepting QR orders)</label>
                        </div>
                    </div>

                    <div class="col-12 pt-2 border-top">
                        <div class="text-uppercase text-secondary fw-semibold mb-2" style="font-size: 0.7rem; letter-spacing: 0.04em;">
                            <i class="bi bi-printer text-primary me-1"></i> Token &amp; Stall Printer Settings
                        </div>

                        <div class="row g-2">
                            <div class="col-sm-4">
                                <label for="event_token_prefix" class="form-label fw-medium small mb-1">Token Prefix</label>
                                <input
                                    type="text"
                                    id="event_token_prefix"
                                    name="token_prefix"
                                    maxlength="10"
                                    value="{{ old('token_prefix', $event->token_prefix) }}"
                                    class="form-control form-control-sm text-uppercase @error('token_prefix') is-invalid @enderror"
                                    placeholder="e.g. BLR or TKN"
                                >
                                @error('token_prefix')
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-sm-8">
                                <label for="event_printer_mode" class="form-label fw-medium small mb-1">Stall Printer Mode</label>
                                @php
                                    $directWindowsSupported = app(\App\Services\ThermalPrinterService::class)->isDirectWindowsSpoolerSupported();
                                    $selectedPrinterMode = old('printer_mode', $event->printer_mode ?: \App\Models\Event::PRINTER_MODE_WINDOWS_USB);
                                @endphp
                                <select id="event_printer_mode" name="printer_mode" class="form-select form-select-sm @error('printer_mode') is-invalid @enderror" data-no-search>
                                    @foreach (\App\Models\Event::PRINTER_MODES as $modeKey => $modeLabel)
                                        <option value="{{ $modeKey }}" {{ $selectedPrinterMode === $modeKey ? 'selected' : '' }}>{{ $modeLabel }}</option>
                                    @endforeach
                                </select>
                                @if (! $directWindowsSupported)
                                    <div class="form-text text-info-emphasis" style="font-size: 0.7rem;">
                                        Hosted on Linux: <strong>Direct Windows / USB Printer</strong> queues raw ESC/POS (no browser popup) for <code>scripts\launch-stall-print-agent.bat</code> on your Windows PC.
                                    </div>
                                @endif
                                @error('printer_mode')
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-sm-7">
                                <label for="event_printer_name" class="form-label fw-medium small mb-1">Stall Printer Name</label>
                                <input
                                    type="text"
                                    id="event_printer_name"
                                    name="printer_name"
                                    maxlength="100"
                                    value="{{ old('printer_name', $event->printer_name) }}"
                                    class="form-control form-control-sm"
                                    placeholder="Blank = Windows Default (e.g. POS-80C)"
                                >
                                <div class="form-text" style="font-size: 0.7rem;">Local printer (<code>POS-80C</code>), LAN share (<code>\\STALL-PC\POS-80C</code>), or blank for default.</div>
                            </div>

                            <div class="col-sm-5">
                                <label for="event_printer_paper_width" class="form-label fw-medium small mb-1">Paper Roll</label>
                                @php
                                    $selectedWidth = (string) old('printer_paper_width', $event->printer_paper_width ?: 80);
                                @endphp
                                <select id="event_printer_paper_width" name="printer_paper_width" class="form-select form-select-sm" data-no-search>
                                    <option value="80" {{ $selectedWidth === '80' ? 'selected' : '' }}>80 mm Thermal</option>
                                    <option value="58" {{ $selectedWidth === '58' ? 'selected' : '' }}>58 mm Thermal</option>
                                </select>
                            </div>

                            <div class="col-12 {{ $selectedPrinterMode === \App\Models\Event::PRINTER_MODE_NETWORK ? '' : 'd-none' }}" id="eventNetworkPrinterFields">
                                <div class="row g-2">
                                    <div class="col-sm-8">
                                        <label for="event_printer_ip" class="form-label fw-medium small mb-1">Printer IP Address</label>
                                        <input
                                            type="text"
                                            id="event_printer_ip"
                                            name="printer_ip"
                                            value="{{ old('printer_ip', $event->printer_ip) }}"
                                            class="form-control form-control-sm @error('printer_ip') is-invalid @enderror"
                                            placeholder="192.168.1.100"
                                        >
                                        @error('printer_ip')
                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    <div class="col-sm-4">
                                        <label for="event_printer_port" class="form-label fw-medium small mb-1">Port</label>
                                        <input
                                            type="number"
                                            id="event_printer_port"
                                            name="printer_port"
                                            value="{{ old('printer_port', $event->printer_port ?: 9100) }}"
                                            class="form-control form-control-sm"
                                        >
                                    </div>
                                </div>
                            </div>

                            <div class="col-12 mt-2">
                                <input type="hidden" name="printer_auto_print" value="0">
                                <div class="form-check form-switch">
                                    <input
                                        class="form-check-input"
                                        type="checkbox"
                                        id="event_printer_auto_print"
                                        name="printer_auto_print"
                                        value="1"
                                        {{ old('printer_auto_print', $event->exists ? $event->printer_auto_print : true) ? 'checked' : '' }}
                                    >
                                    <label class="form-check-label small fw-medium" for="event_printer_auto_print">
                                        Auto-print token automatically when order is placed
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="saas-card h-100 d-flex flex-column">
            <div class="saas-card-header flex-wrap gap-2">
                <div>
                    <h3 class="h6 fw-bold mb-0">
                        <i class="bi bi-box-seam me-1 text-primary"></i> Stall Products Selection
                    </h3>
                    <div class="text-secondary" style="font-size: 0.76rem;">
                        Only selected products appear in this event's QR menu. Newly selected products are marked <strong>In Stock</strong> automatically.
                    </div>
                </div>
                <span class="badge-soft badge-soft-primary" id="selectedProductsCountBadge">0 selected</span>
            </div>

            <div class="saas-card-body border-bottom py-2 px-3 bg-light bg-opacity-50">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="input-group input-group-sm flex-grow-1">
                        <span class="input-group-text bg-white"><i class="bi bi-search text-secondary"></i></span>
                        <input type="search" id="eventProductSearchInput" class="form-control" placeholder="Filter products by name...">
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="selectAllEventProductsBtn">
                        <i class="bi bi-check2-all me-1"></i>Select All
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="clearAllEventProductsBtn">
                        Clear
                    </button>
                </div>
            </div>

            <div class="saas-card-body flex-grow-1 p-0" style="max-height: 460px; overflow-y: auto;">
                @if ($products->isEmpty())
                    <div class="text-center py-5 px-3 text-secondary">
                        <i class="bi bi-box-seam fs-2 d-block mb-2 opacity-50"></i>
                        <div class="fw-semibold text-dark">No active products available</div>
                        <div class="small mt-1">
                            Create products first in <a href="{{ route('admin.products.create') }}">Product Management</a>.
                        </div>
                    </div>
                @else
                    <div class="list-group list-group-flush" id="eventProductsList">
                        @foreach ($products as $product)
                            @php
                                $isChecked = in_array((int) $product->id, $checkedProductIds, true);
                                $currentStatus = $isChecked
                                    ? ($statusMap[$product->id] ?? $statusMap[(string) $product->id] ?? \App\Models\Product::STOCK_IN_STOCK)
                                    : \App\Models\Product::STOCK_IN_STOCK;
                                $isInStock = $currentStatus === \App\Models\Product::STOCK_IN_STOCK;
                            @endphp
                            <div
                                class="list-group-item event-product-row py-2 px-3 d-flex align-items-center justify-content-between gap-3"
                                data-product-name="{{ strtolower($product->name) }}"
                            >
                                <div class="form-check d-flex align-items-center gap-2 mb-0 min-w-0 flex-grow-1">
                                    <input
                                        class="form-check-input event-product-checkbox flex-shrink-0 mt-0"
                                        type="checkbox"
                                        name="product_ids[]"
                                        value="{{ $product->id }}"
                                        id="event_product_{{ $product->id }}"
                                        {{ $isChecked ? 'checked' : '' }}
                                    >
                                    <label class="form-check-label d-flex align-items-center gap-2 min-w-0 flex-grow-1 cursor-pointer" for="event_product_{{ $product->id }}">
                                        @if ($product->image_url)
                                            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="rounded-2 border object-fit-cover flex-shrink-0" style="width: 38px; height: 38px;">
                                        @else
                                            <div class="rounded-2 border bg-light d-flex align-items-center justify-content-center flex-shrink-0 text-secondary" style="width: 38px; height: 38px;">
                                                <i class="bi bi-cup-hot"></i>
                                            </div>
                                        @endif
                                        <div class="min-w-0">
                                            <div class="fw-semibold text-truncate small text-dark">
                                                {{ $product->name }}
                                                @if (! $product->is_active)
                                                    <span class="badge-soft badge-soft-secondary ms-1">Inactive</span>
                                                @endif
                                            </div>
                                            <div class="text-secondary" style="font-size: 0.74rem;">
                                                {{ $currencySymbol }}{{ number_format((float) $product->price, 2) }}
                                                @if ((float) $product->gst_percentage > 0)
                                                    &bull; +{{ rtrim(rtrim(number_format((float) $product->gst_percentage, 2), '0'), '.') }}% GST
                                                @endif
                                                @if ((float) $product->discount_percentage > 0)
                                                    &bull; {{ rtrim(rtrim(number_format((float) $product->discount_percentage, 2), '0'), '.') }}% OFF
                                                @endif
                                            </div>
                                        </div>
                                    </label>
                                </div>

                                <div class="d-flex align-items-center gap-2 flex-shrink-0 event-product-stock-wrap">
                                    <input
                                        type="hidden"
                                        name="product_stock_statuses[{{ $product->id }}]"
                                        value="{{ $isInStock ? \App\Models\Product::STOCK_IN_STOCK : \App\Models\Product::STOCK_OUT_OF_STOCK }}"
                                        class="event-product-stock-input"
                                        {{ $isChecked ? '' : 'disabled' }}
                                    >
                                    @if ($isEdit)
                                        <select
                                            class="form-select form-select-sm event-product-stock-select {{ $isChecked ? '' : 'd-none' }}"
                                            style="width: 132px;"
                                            aria-label="Stock status for {{ $product->name }}"
                                        >
                                            <option value="{{ \App\Models\Product::STOCK_IN_STOCK }}" {{ $isInStock ? 'selected' : '' }}>In Stock</option>
                                            <option value="{{ \App\Models\Product::STOCK_OUT_OF_STOCK }}" {{ ! $isInStock ? 'selected' : '' }}>Out of Stock</option>
                                        </select>
                                    @else
                                        <span class="badge-soft badge-soft-success event-product-instock-badge {{ $isChecked ? '' : 'd-none' }}">
                                            <i class="bi bi-check-circle-fill me-1"></i>In Stock
                                        </span>
                                    @endif
                                    <span class="text-secondary small event-product-unselected-label {{ $isChecked ? 'd-none' : '' }}">Not selected</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div id="eventProductsEmptyFilter" class="text-center py-4 text-secondary small d-none">
                        No products match your search.
                    </div>
                @endif
            </div>

            <div class="saas-card-body border-top d-flex gap-2 justify-content-end bg-light bg-opacity-50 mt-auto" style="border-bottom-left-radius: 14px; border-bottom-right-radius: 14px;">
                <a href="{{ route('admin.events.index') }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary px-4">
                    <i class="bi {{ $isEdit ? 'bi-check-lg' : 'bi-qr-code' }} me-1"></i> {{ $submitLabel ?? ($isEdit ? 'Update Event' : 'Create Event & Generate QR') }}
                </button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const IN_STOCK = @json(\App\Models\Product::STOCK_IN_STOCK);
    const form = document.getElementById('eventForm');

    function setEventFieldError(inputEl, message) {
        if (!inputEl) return;
        const container = inputEl.parentElement;
        const serverErr = container?.querySelector('.server-invalid-feedback');
        const clientErr = container?.querySelector('.client-invalid-feedback');
        if (serverErr) serverErr.classList.add('d-none');

        if (message) {
            inputEl.classList.add('is-invalid');
            if (clientErr) {
                clientErr.textContent = message;
                clientErr.classList.remove('d-none');
                clientErr.classList.add('d-block');
            }
        } else {
            inputEl.classList.remove('is-invalid');
            if (clientErr) {
                clientErr.textContent = '';
                clientErr.classList.add('d-none');
                clientErr.classList.remove('d-block');
            }
        }
    }

    function updateEventCharCount(inputEl) {
        if (!inputEl) return;
        const counter = document.querySelector('.event-char-count[data-for="' + inputEl.id + '"]');
        if (!counter) return;
        const max = parseInt(counter.getAttribute('data-max') || '0', 10);
        const len = inputEl.value.length;
        counter.textContent = len + ' / ' + max;
        counter.classList.toggle('text-danger', max > 0 && len >= max);
        counter.classList.toggle('fw-semibold', max > 0 && len >= max);
        counter.classList.toggle('text-secondary', !(max > 0 && len >= max));
    }

    document.querySelectorAll('.event-char-count').forEach(function (counter) {
        const inputEl = document.getElementById(counter.getAttribute('data-for') || '');
        if (!inputEl) return;
        updateEventCharCount(inputEl);
        inputEl.addEventListener('input', function () {
            updateEventCharCount(inputEl);
            if (inputEl.value.length <= parseInt(counter.getAttribute('data-max') || '0', 10)) {
                setEventFieldError(inputEl, '');
            }
        });
    });

    document.querySelectorAll('.event-phone-input').forEach(function (phoneEl) {
        phoneEl.addEventListener('input', function () {
            const digitsOnly = phoneEl.value.replace(/\D/g, '').slice(0, 12);
            if (phoneEl.value !== digitsOnly) {
                phoneEl.value = digitsOnly;
            }
            if (digitsOnly.length >= 10 && digitsOnly.length <= 12) {
                setEventFieldError(phoneEl, '');
            }
        });
    });

    function validateEventForm(formEl) {
        const nameEl = formEl.querySelector('input[name="name"]');
        const placeEl = formEl.querySelector('input[name="place"]');
        const addressEl = formEl.querySelector('input[name="address"]');
        const phoneEl = formEl.querySelector('input[name="phone_number"]');
        const detailsEl = formEl.querySelector('textarea[name="details"]');
        let firstInvalid = null;

        if (nameEl) {
            const val = nameEl.value.trim();
            if (!val) {
                setEventFieldError(nameEl, 'Event name is required.');
                firstInvalid = firstInvalid || nameEl;
            } else if (val.length > 80) {
                setEventFieldError(nameEl, 'Event name must not exceed 80 characters.');
                firstInvalid = firstInvalid || nameEl;
            } else {
                setEventFieldError(nameEl, '');
            }
        }

        if (placeEl) {
            const val = placeEl.value.trim();
            if (!val) {
                setEventFieldError(placeEl, 'Event place is required.');
                firstInvalid = firstInvalid || placeEl;
            } else if (val.length > 150) {
                setEventFieldError(placeEl, 'Event place must not exceed 150 characters.');
                firstInvalid = firstInvalid || placeEl;
            } else {
                setEventFieldError(placeEl, '');
            }
        }

        if (addressEl) {
            const val = addressEl.value.trim();
            if (!val) {
                setEventFieldError(addressEl, 'Event address is required.');
                firstInvalid = firstInvalid || addressEl;
            } else if (val.length > 150) {
                setEventFieldError(addressEl, 'Event address must not exceed 150 characters.');
                firstInvalid = firstInvalid || addressEl;
            } else {
                setEventFieldError(addressEl, '');
            }
        }

        if (phoneEl) {
            const val = phoneEl.value.trim();
            if (!val) {
                setEventFieldError(phoneEl, 'Phone number is required.');
                firstInvalid = firstInvalid || phoneEl;
            } else if (!/^[0-9]+$/.test(val)) {
                setEventFieldError(phoneEl, 'Phone number must contain only digits.');
                firstInvalid = firstInvalid || phoneEl;
            } else if (val.length < 10 || val.length > 12) {
                setEventFieldError(phoneEl, 'Phone number must be 10 to 12 digits.');
                firstInvalid = firstInvalid || phoneEl;
            } else {
                setEventFieldError(phoneEl, '');
            }
        }

        if (detailsEl) {
            const val = detailsEl.value.replace(/\r\n|\r/g, '\n').trim();
            if (val.length > 150) {
                setEventFieldError(detailsEl, 'Event details must not exceed 150 characters.');
                firstInvalid = firstInvalid || detailsEl;
            } else {
                setEventFieldError(detailsEl, '');
            }
        }

        return firstInvalid;
    }

    if (form) {
        form.addEventListener('submit', function (e) {
            const firstInvalid = validateEventForm(form);
            if (firstInvalid) {
                e.preventDefault();
                firstInvalid.focus();
            }
        });
    }

    const printerModeSelect = document.getElementById('event_printer_mode');
    const networkPrinterFields = document.getElementById('eventNetworkPrinterFields');
    if (printerModeSelect && networkPrinterFields) {
        printerModeSelect.addEventListener('change', function () {
            networkPrinterFields.classList.toggle('d-none', printerModeSelect.value !== 'network');
        });
    }

    // Stall product selection & automatic In Stock marking
    const countBadge = document.getElementById('selectedProductsCountBadge');
    const searchInput = document.getElementById('eventProductSearchInput');
    const emptyFilterEl = document.getElementById('eventProductsEmptyFilter');
    const selectAllBtn = document.getElementById('selectAllEventProductsBtn');
    const clearAllBtn = document.getElementById('clearAllEventProductsBtn');
    const productRows = Array.from(document.querySelectorAll('.event-product-row'));

    function syncRowState(row, forceInStockOnCheck) {
        const checkbox = row.querySelector('.event-product-checkbox');
        const stockInput = row.querySelector('.event-product-stock-input');
        const stockSelect = row.querySelector('.event-product-stock-select');
        const inStockBadge = row.querySelector('.event-product-instock-badge');
        const unselectedLabel = row.querySelector('.event-product-unselected-label');

        const checked = !!checkbox?.checked;
        if (stockInput) {
            stockInput.disabled = !checked;
            if (checked && forceInStockOnCheck) {
                stockInput.value = IN_STOCK;
            }
        }

        if (stockSelect) {
            if (checked && forceInStockOnCheck) {
                stockSelect.value = IN_STOCK;
            }
            stockSelect.classList.toggle('d-none', !checked);
        }

        if (inStockBadge) {
            inStockBadge.classList.toggle('d-none', !checked);
        }

        if (unselectedLabel) {
            unselectedLabel.classList.toggle('d-none', checked);
        }

        row.classList.toggle('bg-primary-subtle', checked);
        row.classList.toggle('bg-opacity-10', checked);
    }

    function updateSelectedCount() {
        if (!countBadge) return;
        const checkedCount = productRows.filter((row) => row.querySelector('.event-product-checkbox')?.checked).length;
        countBadge.textContent = checkedCount + ' selected';
    }

    productRows.forEach(function (row) {
        const checkbox = row.querySelector('.event-product-checkbox');
        const stockInput = row.querySelector('.event-product-stock-input');
        const stockSelect = row.querySelector('.event-product-stock-select');

        syncRowState(row, false);

        checkbox?.addEventListener('change', function () {
            // Checking a product always marks it In Stock.
            syncRowState(row, checkbox.checked);
            updateSelectedCount();
        });

        stockSelect?.addEventListener('change', function () {
            if (stockInput) {
                stockInput.value = stockSelect.value;
            }
        });
    });

    updateSelectedCount();

    searchInput?.addEventListener('input', function () {
        const query = (searchInput.value || '').trim().toLowerCase();
        let visible = 0;

        productRows.forEach(function (row) {
            const match = !query || (row.getAttribute('data-product-name') || '').includes(query);
            row.classList.toggle('d-none', !match);
            if (match) visible++;
        });

        emptyFilterEl?.classList.toggle('d-none', visible > 0 || productRows.length === 0);
    });

    selectAllBtn?.addEventListener('click', function () {
        productRows.forEach(function (row) {
            if (row.classList.contains('d-none')) return;
            const checkbox = row.querySelector('.event-product-checkbox');
            if (checkbox && !checkbox.checked) {
                checkbox.checked = true;
                syncRowState(row, true);
            }
        });
        updateSelectedCount();
    });

    clearAllBtn?.addEventListener('click', function () {
        productRows.forEach(function (row) {
            if (row.classList.contains('d-none')) return;
            const checkbox = row.querySelector('.event-product-checkbox');
            if (checkbox && checkbox.checked) {
                checkbox.checked = false;
                syncRowState(row, false);
            }
        });
        updateSelectedCount();
    });
});
</script>
@endpush
