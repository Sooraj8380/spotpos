<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function __construct(private readonly SettingService $settings)
    {
    }

    public function index(): View
    {
        return view('admin.settings.index', [
            'settings' => $this->settings->allForDisplay(),
            'stallPrintAgentKey' => $this->settings->ensureStallPrintAgentKey(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            // Shop
            'shop_name' => ['required', 'string', 'max:150'],
            'shop_logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'shop_banner' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'shop_contact_number' => ['nullable', 'string', 'max:30'],
            'shop_email' => ['nullable', 'email', 'max:150'],
            'shop_address' => ['nullable', 'string', 'max:500'],
            'currency_symbol' => ['required', 'string', 'max:10'],

            // GST
            'gstin' => ['nullable', 'string', 'max:30'],

            // Razorpay
            'razorpay_mode' => ['required', 'in:test,live'],
            'razorpay_key_id' => ['nullable', 'string', 'max:200'],
            'razorpay_key_secret' => ['nullable', 'string', 'max:200'],
            'razorpay_webhook_secret' => ['nullable', 'string', 'max:200'],

            // Printer
            'printer_driver' => ['required', 'in:log,network,windows_usb,stall_browser'],
            'printer_name' => ['nullable', 'string', 'max:100'],
            'printer_connection' => ['required', 'in:network,usb,browser'],
            'printer_ip' => ['nullable', 'required_if:printer_driver,network', 'ip', 'max:45'],
            'printer_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'printer_paper_width' => ['required', 'in:58,80'],
            'printer_auto_print' => ['nullable', 'boolean'],
        ]);

        // Handle logo upload
        if ($request->hasFile('shop_logo')) {
            $oldLogo = $this->settings->get('shop_logo');
            if ($oldLogo) {
                Storage::disk('public')->delete($oldLogo);
            }
            $logoPath = $request->file('shop_logo')->store('shop', 'public');
            $this->settings->set('shop_logo', $logoPath, 'shop');
        }

        // Handle top storefront banner upload
        if ($request->hasFile('shop_banner')) {
            $oldBanner = $this->settings->get('shop_banner');
            if ($oldBanner) {
                Storage::disk('public')->delete($oldBanner);
            }
            $bannerPath = $request->file('shop_banner')->store('shop', 'public');
            $this->settings->set('shop_banner', $bannerPath, 'shop');
        }

        $plainMap = [
            'shop' => ['shop_name', 'shop_contact_number', 'shop_email', 'shop_address', 'currency_symbol'],
            'gst' => ['gstin'],
            'razorpay' => ['razorpay_mode'],
            'printer' => ['printer_driver', 'printer_name', 'printer_connection', 'printer_ip', 'printer_port', 'printer_paper_width'],
        ];

        foreach ($plainMap as $group => $keys) {
            foreach ($keys as $key) {
                $this->settings->set($key, $validated[$key] ?? null, $group);
            }
        }

        // Boolean toggles
        $this->settings->set('printer_auto_print', $request->boolean('printer_auto_print') ? '1' : '0', 'printer');

        // Sensitive API credentials: only update if user entered a new non-empty secret!
        $sensitiveMap = [
            'razorpay_key_id' => 'razorpay',
            'razorpay_key_secret' => 'razorpay',
            'razorpay_webhook_secret' => 'razorpay',
        ];

        foreach ($sensitiveMap as $key => $group) {
            $newSecret = trim((string) ($validated[$key] ?? ''));
            if ($newSecret !== '') {
                $this->settings->set($key, $newSecret, $group, true, true);
            }
        }

        return back()->with('success', 'Settings saved securely.');
    }
}
