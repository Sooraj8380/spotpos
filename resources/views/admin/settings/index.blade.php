@extends('admin.layouts.app')

@section('title', 'Settings')
@section('page-title', 'Admin Settings')
@section('page-subtitle', 'Configure shop details, GSTIN, and ESC/POS printer')

@push('styles')
<style>
    @media (min-width: 992px) {
        .settings-split-left {
            border-right: 1px solid #f1f5f9;
            padding-right: 1.5rem;
        }
        .settings-split-right {
            padding-left: 1.5rem;
        }
    }
    @media (max-width: 991.98px) {
        .settings-split-left {
            border-bottom: 1px solid #f1f5f9;
            padding-bottom: 1.5rem;
        }
    }
</style>
@endpush

@section('content')
<form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')

    <div class="row g-4">
        <!-- Shop Information & GST Configuration -->
        <div class="col-12">
            <div class="saas-card">
                <div class="saas-card-header">
                    <h3 class="h6 fw-bold mb-0"><i class="bi bi-shop me-2 text-primary"></i>Shop Information &amp; GST Configuration</h3>
                </div>
                <div class="saas-card-body">
                    <div class="row g-4">
                        <!-- Left Section: Business & Contact Details -->
                        <div class="col-lg-6 settings-split-left">
                            <div class="d-flex align-items-center gap-2 text-uppercase text-secondary fw-semibold mb-3" style="font-size: 0.72rem; letter-spacing: 0.04em;">
                                <i class="bi bi-building text-primary"></i>
                                <span>Business &amp; Contact Details</span>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-sm-8">
                                    <label class="form-label small fw-medium">Shop Name <span class="text-danger">*</span></label>
                                    <input type="text" name="shop_name" value="{{ old('shop_name', $settings['shop_name'] ?? 'SpotPOS Cafe & Bistro') }}" class="form-control" required>
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label small fw-medium">Currency Symbol <span class="text-danger">*</span></label>
                                    <input type="text" name="currency_symbol" value="{{ old('currency_symbol', $settings['currency_symbol'] ?? '₹') }}" class="form-control" required>
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-medium">Contact Number</label>
                                    <input type="text" name="shop_contact_number" value="{{ old('shop_contact_number', $settings['shop_contact_number'] ?? '') }}" class="form-control">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-medium">Email Address</label>
                                    <input type="email" name="shop_email" value="{{ old('shop_email', $settings['shop_email'] ?? '') }}" class="form-control">
                                </div>
                            </div>

                            <div>
                                <label class="form-label small fw-medium">Shop Address</label>
                                <textarea name="shop_address" rows="4" class="form-control">{{ old('shop_address', $settings['shop_address'] ?? '') }}</textarea>
                            </div>
                        </div>

                        <!-- Right Section: GST & Storefront Media -->
                        <div class="col-lg-6 settings-split-right">
                            <div class="d-flex align-items-center gap-2 text-uppercase text-secondary fw-semibold mb-3" style="font-size: 0.72rem; letter-spacing: 0.04em;">
                                <i class="bi bi-percent text-primary"></i>
                                <span>GST &amp; Storefront Media</span>
                            </div>

                            <div class="mb-3">
                                <label for="gstin" class="form-label small fw-medium">GSTIN</label>
                                <input type="text" id="gstin" name="gstin" value="{{ old('gstin', $settings['gstin'] ?? '') }}" class="form-control" placeholder="e.g. 29ABCDE1234F1Z5">
                                <div class="form-text small">Shown on customer receipts and thermal bills. GST rates are managed per product.</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-medium">Shop Logo</label>
                                <div class="d-flex align-items-center gap-3">
                                    <div class="flex-grow-1">
                                        <input type="file" name="shop_logo" accept="image/png,image/jpeg,image/webp" class="form-control form-control-sm">
                                    </div>
                                    @if (! empty($settings['shop_logo']))
                                        <div class="rounded border bg-light p-1 flex-shrink-0">
                                            <img src="{{ \App\Support\PublicMedia::url($settings['shop_logo']) }}" alt="Shop Logo" class="rounded d-block" style="height: 44px; width: 44px; object-fit: contain;">
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div>
                                <label class="form-label small fw-medium">Shop Top Banner Image <span class="text-secondary fw-normal">(for /shop QR menu)</span></label>
                                <input type="file" name="shop_banner" accept="image/png,image/jpeg,image/webp" class="form-control form-control-sm">
                                @if (! empty($settings['shop_banner']))
                                    <div class="mt-2">
                                        <img src="{{ \App\Support\PublicMedia::url($settings['shop_banner']) }}" alt="Shop Banner" class="rounded border w-100 object-fit-cover" style="height: 82px;">
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Thermal Printer Configuration -->
        <div class="col-12">
            <div class="saas-card">
                <div class="saas-card-header">
                    <h3 class="h6 fw-bold mb-0"><i class="bi bi-printer me-2 text-primary"></i>POS-80C Thermal Printer Configuration</h3>
                </div>
                <div class="saas-card-body">
                    @php
                        $selectedDriver = old('printer_driver', $settings['printer_driver'] ?? 'auto');
                        $selectedPaper = (string) old('printer_paper_width', $settings['printer_paper_width'] ?? '80');
                        $isNetworkDriver = $selectedDriver === 'network';
                        $driverOptions = [
                            'auto' => 'Smart Auto-Print (Local USB / Live Silent Print Connector)',
                            'windows_usb' => 'Windows USB / Raw ESC/POS (Direct Silent Print)',
                            'network' => 'Direct Network Thermal Printer (IP:9100)',
                            'stall_browser' => 'Browser Print Dialog (Manual Fallback)',
                            'log' => 'Log Only (Testing / Dry Run)',
                        ];
                    @endphp
                    <input type="hidden" name="printer_connection" value="{{ old('printer_connection', $settings['printer_connection'] ?? 'auto') }}">
                    <input type="hidden" name="printer_port" value="{{ old('printer_port', $settings['printer_port'] ?? '9100') }}">

                    <div class="row g-3 align-items-start" id="settingsPrinterFieldsRow">
                        <div class="{{ $isNetworkDriver ? 'col-md-6 col-lg-4' : 'col-md-6 col-lg-5' }}" id="settingsPrinterDriverWrap">
                            <label for="settings_printer_driver" class="form-label small fw-medium">Default Print Mode</label>
                            <select id="settings_printer_driver" name="printer_driver" class="form-select">
                                @foreach ($driverOptions as $driverKey => $driverLabel)
                                    <option value="{{ $driverKey }}" {{ $selectedDriver === $driverKey ? 'selected' : '' }}>
                                        {{ $driverLabel }}
                                    </option>
                                @endforeach
                            </select>
                            <div class="form-text" style="font-size: 0.72rem;">Smart Auto-Print runs raw ESC/POS directly on Windows and queues silently for the Windows Print Connector on Live (no browser popup or kiosk mode).</div>
                        </div>
                        <div class="{{ $isNetworkDriver ? 'col-md-6 col-lg-3' : 'col-md-6 col-lg-4' }}" id="settingsPrinterNameWrap">
                            <label for="settings_printer_name" class="form-label small fw-medium">Thermal Printer Name</label>
                            <input type="text" id="settings_printer_name" name="printer_name" value="{{ old('printer_name', $settings['printer_name'] ?? 'POS-80C') }}" class="form-control" placeholder="POS-80C">
                            <div class="form-text" style="font-size: 0.72rem;">Target Windows / thermal printer (e.g. <code>POS-80C</code>).</div>
                        </div>
                        <div class="{{ $isNetworkDriver ? 'col-md-6 col-lg-2' : 'col-md-6 col-lg-3' }}" id="settingsPrinterWidthWrap">
                            <label for="settings_printer_paper_width" class="form-label small fw-medium">Roll Width</label>
                            <select id="settings_printer_paper_width" name="printer_paper_width" class="form-select">
                                <option value="80" {{ $selectedPaper === '80' ? 'selected' : '' }}>80mm Thermal</option>
                                <option value="58" {{ $selectedPaper === '58' ? 'selected' : '' }}>58mm Thermal</option>
                            </select>
                        </div>
                        <div class="col-md-6 col-lg-3 {{ $isNetworkDriver ? '' : 'd-none' }}" id="settingsPrinterIpWrap">
                            <label for="settings_printer_ip" class="form-label small fw-medium">Network Printer IP</label>
                            <input type="text" id="settings_printer_ip" name="printer_ip" value="{{ old('printer_ip', $settings['printer_ip'] ?? '192.168.1.100') }}" class="form-control" placeholder="192.168.1.100">
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label small fw-medium mb-1">USB Print Agent Keys <span class="text-secondary fw-normal">(isolated per event)</span></label>
                        <div class="form-control bg-light text-secondary small">
                            Each event has its own isolated Print Agent Key and 1-click Windows Silent Print Connector (<code>.zip</code>). Download it from <strong>Edit Event</strong>, <strong>Stall Counter</strong>, or <strong>Print Logs</strong>.
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-4 mt-3">
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="printer_auto_print" value="0">
                            <input class="form-check-input" type="checkbox" id="printer_auto_print" name="printer_auto_print" value="1" {{ old('printer_auto_print', $settings['printer_auto_print'] ?? '1') == '1' ? 'checked' : '' }}>
                            <label class="form-check-label small fw-medium" for="printer_auto_print">Automatically print token ticket on verified payment</label>
                        </div>
                        <div class="form-check mb-0">
                            <input type="hidden" name="printer_print_logo" value="0">
                            <input class="form-check-input" type="checkbox" id="printer_print_logo" name="printer_print_logo" value="1" {{ old('printer_print_logo', $settings['printer_print_logo'] ?? '1') == '1' ? 'checked' : '' }}>
                            <label class="form-check-label small fw-medium" for="printer_print_logo">Print logo image in the token bill</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- MSG91 WhatsApp Order Confirmation -->
        <div class="col-12">
            <div class="saas-card">
                <div class="saas-card-header d-flex align-items-center justify-content-between gap-2 flex-wrap">
                    <h3 class="h6 fw-bold mb-0"><i class="bi bi-whatsapp me-2 text-success"></i>MSG91 WhatsApp Order Confirmation</h3>
                    <span class="badge-soft {{ ($msg91Defaults['msg91_enabled'] ?? '0') === '1' && $msg91AuthConfigured ? 'badge-soft-success' : 'badge-soft-secondary' }}">
                        {{ ($msg91Defaults['msg91_enabled'] ?? '0') === '1' && $msg91AuthConfigured ? 'Configured' : 'Inactive' }}
                    </span>
                </div>
                <div class="saas-card-body">
                    <div class="row g-3">
                        <div class="col-md-6 col-lg-4">
                            <label for="msg91_auth_key" class="form-label small fw-medium">
                                MSG91 Auth Key
                                @if ($msg91AuthConfigured)
                                    <span class="text-success fw-normal">({{ $msg91AuthMasked }})</span>
                                @endif
                            </label>
                            <input
                                type="password"
                                id="msg91_auth_key"
                                name="msg91_auth_key"
                                class="form-control"
                                autocomplete="new-password"
                                placeholder="{{ $msg91AuthConfigured ? 'Leave blank to keep existing key' : 'Enter MSG91 authkey' }}"
                            >
                            <div class="form-text" style="font-size: 0.72rem;">Stored encrypted in the database; falls back to <code>MSG91_AUTH_KEY</code> in <code>.env</code>.</div>
                        </div>

                        <div class="col-md-6 col-lg-3">
                            <label for="msg91_integrated_number" class="form-label small fw-medium">Integrated WhatsApp Number</label>
                            <input
                                type="text"
                                id="msg91_integrated_number"
                                name="msg91_integrated_number"
                                value="{{ old('msg91_integrated_number', $msg91Defaults['msg91_integrated_number'] ?? '917736940405') }}"
                                class="form-control"
                                placeholder="917736940405"
                            >
                        </div>

                        <div class="col-md-6 col-lg-3">
                            <label for="msg91_template_name" class="form-label small fw-medium">Template Name</label>
                            <input
                                type="text"
                                id="msg91_template_name"
                                name="msg91_template_name"
                                value="{{ old('msg91_template_name', $msg91Defaults['msg91_template_name'] ?? 'event_order_confirmation') }}"
                                class="form-control"
                                placeholder="event_order_confirmation"
                            >
                        </div>

                        <div class="col-md-3 col-lg-1">
                            <label for="msg91_template_language" class="form-label small fw-medium">Lang</label>
                            <input
                                type="text"
                                id="msg91_template_language"
                                name="msg91_template_language"
                                value="{{ old('msg91_template_language', $msg91Defaults['msg91_template_language'] ?? 'en') }}"
                                class="form-control"
                                placeholder="en"
                            >
                        </div>

                        <div class="col-md-3 col-lg-1">
                            <label for="msg91_default_country_code" class="form-label small fw-medium">Code</label>
                            <input
                                type="text"
                                id="msg91_default_country_code"
                                name="msg91_default_country_code"
                                value="{{ old('msg91_default_country_code', $msg91Defaults['msg91_default_country_code'] ?? '91') }}"
                                class="form-control"
                                placeholder="91"
                            >
                        </div>

                        <div class="col-md-6 col-lg-4">
                            <label for="msg91_namespace" class="form-label small fw-medium">Template Namespace <span class="text-secondary fw-normal">(optional)</span></label>
                            <input
                                type="text"
                                id="msg91_namespace"
                                name="msg91_namespace"
                                value="{{ old('msg91_namespace', $msg91Defaults['msg91_namespace'] ?? '') }}"
                                class="form-control"
                                placeholder="Leave blank for null"
                            >
                        </div>
                    </div>

                    <hr class="my-3 text-secondary opacity-25">

                    <div class="small fw-semibold text-secondary mb-2">Template Body Variables (<code>body_1</code> – <code>body_6</code>)</div>
                    <div class="row g-3">
                        @foreach ([
                            'msg91_body_1' => 'body_1',
                            'msg91_body_2' => 'body_2',
                            'msg91_body_3' => 'body_3',
                            'msg91_body_4' => 'body_4',
                            'msg91_body_5' => 'body_5',
                            'msg91_body_6' => 'body_6',
                        ] as $fieldName => $slotLabel)
                            <div class="col-sm-6 col-lg-4">
                                <label for="{{ $fieldName }}" class="form-label small fw-medium"><code>{{ $slotLabel }}</code></label>
                                <select id="{{ $fieldName }}" name="{{ $fieldName }}" class="form-select form-select-sm">
                                    @foreach ($whatsappTemplateFields as $optionKey => $optionLabel)
                                        <option value="{{ $optionKey }}" {{ old($fieldName, $msg91Defaults[$fieldName] ?? '') === $optionKey ? 'selected' : '' }}>
                                            {{ $optionLabel }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-4 mt-3">
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="msg91_enabled" value="0">
                            <input class="form-check-input" type="checkbox" id="msg91_enabled" name="msg91_enabled" value="1" {{ old('msg91_enabled', $msg91Defaults['msg91_enabled'] ?? '0') == '1' ? 'checked' : '' }}>
                            <label class="form-check-label small fw-medium" for="msg91_enabled">Send WhatsApp confirmation after verified payment</label>
                        </div>
                        <div class="form-check mb-0">
                            <input type="hidden" name="msg91_send_for_non_event" value="0">
                            <input class="form-check-input" type="checkbox" id="msg91_send_for_non_event" name="msg91_send_for_non_event" value="1" {{ old('msg91_send_for_non_event', $msg91Defaults['msg91_send_for_non_event'] ?? '1') == '1' ? 'checked' : '' }}>
                            <label class="form-check-label small fw-medium" for="msg91_send_for_non_event">Also send for non-event (/shop) orders</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-4">
        <button type="submit" class="btn btn-primary px-4">
            <i class="bi bi-check2-circle me-1"></i> Save All Settings
        </button>
    </div>
</form>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const driverSelect = document.getElementById('settings_printer_driver');
    const driverWrap = document.getElementById('settingsPrinterDriverWrap');
    const nameWrap = document.getElementById('settingsPrinterNameWrap');
    const widthWrap = document.getElementById('settingsPrinterWidthWrap');
    const ipWrap = document.getElementById('settingsPrinterIpWrap');
    if (driverSelect && ipWrap) {
        const syncIp = function () {
            const isNetwork = driverSelect.value === 'network';
            ipWrap.classList.toggle('d-none', !isNetwork);
            if (driverWrap && nameWrap && widthWrap) {
                driverWrap.className = isNetwork ? 'col-md-6 col-lg-4' : 'col-md-6 col-lg-5';
                nameWrap.className = isNetwork ? 'col-md-6 col-lg-3' : 'col-md-6 col-lg-4';
                widthWrap.className = isNetwork ? 'col-md-6 col-lg-2' : 'col-md-6 col-lg-3';
            }
        };
        driverSelect.addEventListener('change', syncIp);
        syncIp();
    }
});
</script>
@endpush
