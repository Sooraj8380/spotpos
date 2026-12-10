@extends('admin.layouts.app')

@section('title', 'Settings')
@section('page-title', 'Admin Settings')
@section('page-subtitle', 'Configure shop details, GSTIN, Razorpay, and ESC/POS printer')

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

        <!-- Razorpay API Configuration -->
        <div class="col-12">
            <div class="saas-card">
                <div class="saas-card-header">
                    <h3 class="h6 fw-bold mb-0"><i class="bi bi-credit-card me-2 text-primary"></i>Razorpay API Configuration</h3>
                    <span class="badge-soft badge-soft-secondary"><i class="bi bi-shield-lock"></i> Encrypted</span>
                </div>
                <div class="saas-card-body">
                    <div class="alert alert-light border small py-2 mb-3">
                        Sensitive API secrets are encrypted and masked. Leave blank to keep existing credentials or `.env` values.
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-medium">Gateway Mode</label>
                            <select name="razorpay_mode" class="form-select">
                                <option value="test" {{ ($settings['razorpay_mode'] ?? 'test') === 'test' ? 'selected' : '' }}>Test / Sandbox</option>
                                <option value="live" {{ ($settings['razorpay_mode'] ?? '') === 'live' ? 'selected' : '' }}>Live Production</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-medium">
                                Razorpay Key ID
                                @if (! empty($settings['razorpay_key_id']['has_value']))
                                    <span class="badge-soft badge-soft-success ms-1">Configured ({{ $settings['razorpay_key_id']['masked'] }})</span>
                                @endif
                            </label>
                            <input type="password" name="razorpay_key_id" class="form-control" autocomplete="new-password" placeholder="Enter new Key ID to update">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-medium">
                                Razorpay Key Secret
                                @if (! empty($settings['razorpay_key_secret']['has_value']))
                                    <span class="badge-soft badge-soft-success ms-1">Configured ({{ $settings['razorpay_key_secret']['masked'] }})</span>
                                @endif
                            </label>
                            <input type="password" name="razorpay_key_secret" class="form-control" autocomplete="new-password" placeholder="Enter new Key Secret to update">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-medium">
                                Razorpay Webhook Secret
                                @if (! empty($settings['razorpay_webhook_secret']['has_value']))
                                    <span class="badge-soft badge-soft-success ms-1">Configured ({{ $settings['razorpay_webhook_secret']['masked'] }})</span>
                                @endif
                            </label>
                            <input type="password" name="razorpay_webhook_secret" class="form-control" autocomplete="new-password" placeholder="Enter new Webhook Secret to update">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Thermal Printer Configuration -->
        <div class="col-12">
            <div class="saas-card">
                <div class="saas-card-header">
                    <h3 class="h6 fw-bold mb-0"><i class="bi bi-printer me-2 text-primary"></i>ESC/POS Thermal Printer Configuration</h3>
                </div>
                <div class="saas-card-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label small fw-medium">Driver</label>
                            <select name="printer_driver" class="form-select">
                                <option value="windows_usb" {{ ($settings['printer_driver'] ?? '') === 'windows_usb' ? 'selected' : '' }}>Direct Windows / USB (Raw ESC/POS, No Popup)</option>
                                <option value="stall_browser" {{ ($settings['printer_driver'] ?? '') === 'stall_browser' ? 'selected' : '' }}>Browser Pull Auto-Print (Uses Browser Print Dialog)</option>
                                <option value="network" {{ ($settings['printer_driver'] ?? '') === 'network' ? 'selected' : '' }}>Network ESC/POS (IP:9100)</option>
                                <option value="log" {{ ($settings['printer_driver'] ?? 'log') === 'log' ? 'selected' : '' }}>Log / Sandbox</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-medium">Printer Name <span class="text-secondary fw-normal">(blank = Default)</span></label>
                            <input type="text" name="printer_name" value="{{ old('printer_name', $settings['printer_name'] ?? 'POS-80C') }}" class="form-control" placeholder="e.g. POS-80C">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-medium">Connection</label>
                            <select name="printer_connection" class="form-select">
                                <option value="usb" {{ ($settings['printer_connection'] ?? '') === 'usb' ? 'selected' : '' }}>USB / Windows</option>
                                <option value="network" {{ ($settings['printer_connection'] ?? 'network') === 'network' ? 'selected' : '' }}>LAN / TCP</option>
                                <option value="browser" {{ ($settings['printer_connection'] ?? '') === 'browser' ? 'selected' : '' }}>Browser Print</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-medium">Printer IP</label>
                            <input type="text" name="printer_ip" value="{{ old('printer_ip', $settings['printer_ip'] ?? '192.168.1.100') }}" class="form-control">
                        </div>
                        <div class="col-md-1">
                            <label class="form-label small fw-medium">Port</label>
                            <input type="number" name="printer_port" value="{{ old('printer_port', $settings['printer_port'] ?? '9100') }}" class="form-control" required>
                        </div>
                        <div class="col-md-1">
                            <label class="form-label small fw-medium">Width</label>
                            <select name="printer_paper_width" class="form-select">
                                <option value="80" {{ ($settings['printer_paper_width'] ?? '80') == '80' ? 'selected' : '' }}>80 mm</option>
                                <option value="58" {{ ($settings['printer_paper_width'] ?? '') == '58' ? 'selected' : '' }}>58 mm</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-check form-switch mt-3">
                        <input class="form-check-input" type="checkbox" id="printer_auto_print" name="printer_auto_print" value="1" {{ old('printer_auto_print', $settings['printer_auto_print'] ?? '0') == '1' ? 'checked' : '' }}>
                        <label class="form-check-label small fw-medium" for="printer_auto_print">Automatically print token ticket on verified payment</label>
                    </div>
                    <div class="mt-3 pt-3 border-top">
                        <label class="form-label small fw-medium mb-1">Stall Print Agent Key <span class="text-secondary fw-normal">(for <code>scripts\launch-stall-print-agent.bat</code>)</span></label>
                        <input type="text" readonly class="form-control form-control-sm font-monospace bg-light" value="{{ $stallPrintAgentKey ?? '' }}" onclick="this.select()">
                        <div class="form-text" style="font-size: 0.72rem;">Pass this key to the Windows stall print agent when SpotPOS is hosted on a remote Linux server.</div>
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
