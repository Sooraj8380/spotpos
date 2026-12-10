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
                    <input type="hidden" name="printer_driver" value="windows_usb">
                    <input type="hidden" name="printer_connection" value="usb">
                    <input type="hidden" name="printer_ip" value="{{ old('printer_ip', $settings['printer_ip'] ?? '127.0.0.1') }}">
                    <input type="hidden" name="printer_port" value="9100">
                    <input type="hidden" name="printer_paper_width" value="80">

                    <div class="row g-3 align-items-end">
                        <div class="col-md-5">
                            <label class="form-label small fw-medium">Thermal Printer Name</label>
                            <input type="text" name="printer_name" value="{{ old('printer_name', $settings['printer_name'] ?? 'POS-80C') }}" class="form-control" placeholder="POS-80C">
                            <div class="form-text" style="font-size: 0.72rem;">Direct USB ESC/POS printing (80mm thermal roll).</div>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-medium mb-1">Stall Print Agent Key <span class="text-secondary fw-normal">(auto-embedded in the downloadable Windows Print Connector)</span></label>
                            <input type="text" readonly class="form-control font-monospace bg-light" value="{{ $stallPrintAgentKey ?? '' }}" onclick="this.select()">
                            <div class="form-text" style="font-size: 0.72rem;">Used by the Windows print agent on the PC connected to <code>POS-80C</code>.</div>
                        </div>
                    </div>
                    <div class="form-check form-switch mt-3">
                        <input class="form-check-input" type="checkbox" id="printer_auto_print" name="printer_auto_print" value="1" {{ old('printer_auto_print', $settings['printer_auto_print'] ?? '1') == '1' ? 'checked' : '' }}>
                        <label class="form-check-label small fw-medium" for="printer_auto_print">Automatically print token ticket on verified payment</label>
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
