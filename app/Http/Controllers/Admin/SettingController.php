<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Msg91WhatsAppService;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function __construct(private readonly SettingService $settings)
    {
    }

    public function index(): View
    {
        $display = $this->settings->allForDisplay();
        $envAuthKey = trim((string) config('services.msg91.auth_key', ''));
        $dbAuthKey = $display['msg91_auth_key'] ?? null;

        return view('admin.settings.index', [
            'settings' => $display,
            'whatsappTemplateFields' => Msg91WhatsAppService::AVAILABLE_TEMPLATE_FIELDS,
            'msg91AuthConfigured' => (! empty($dbAuthKey['has_value'])) || $envAuthKey !== '',
            'msg91AuthMasked' => ! empty($dbAuthKey['has_value'])
                ? (string) $dbAuthKey['masked']
                : ($envAuthKey !== '' ? 'Configured in .env (••••' . substr($envAuthKey, -4) . ')' : ''),
            'msg91Defaults' => [
                'msg91_enabled' => filter_var($this->settings->get('msg91_enabled', false), FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
                'msg91_send_for_non_event' => filter_var($this->settings->get('msg91_send_for_non_event', true), FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
                'msg91_integrated_number' => (string) $this->settings->get('msg91_integrated_number', '917736940405'),
                'msg91_template_name' => (string) $this->settings->get('msg91_template_name', 'event_order_confirmation'),
                'msg91_template_language' => (string) $this->settings->get('msg91_template_language', 'en'),
                'msg91_namespace' => (string) ($this->settings->get('msg91_namespace', '') ?? ''),
                'msg91_default_country_code' => (string) $this->settings->get('msg91_default_country_code', '91'),
                'msg91_body_1' => (string) $this->settings->get('msg91_body_1', 'token_number'),
                'msg91_body_2' => (string) $this->settings->get('msg91_body_2', 'ordered_at'),
                'msg91_body_3' => (string) $this->settings->get('msg91_body_3', 'event_name'),
                'msg91_body_4' => (string) $this->settings->get('msg91_body_4', 'items_names'),
                'msg91_body_5' => (string) $this->settings->get('msg91_body_5', 'total_products'),
                'msg91_body_6' => (string) $this->settings->get('msg91_body_6', 'total_amount'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $templateFieldRule = ['nullable', 'string', Rule::in(array_keys(Msg91WhatsAppService::AVAILABLE_TEMPLATE_FIELDS))];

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

            // Printer
            'printer_driver' => ['required', 'in:auto,log,network,windows_usb,stall_browser'],
            'printer_name' => ['nullable', 'string', 'max:100'],
            'printer_connection' => ['nullable', 'in:auto,network,usb,browser,log'],
            'printer_ip' => ['nullable', 'required_if:printer_driver,network', 'ip', 'max:45'],
            'printer_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'printer_paper_width' => ['required', 'in:58,80'],
            'printer_auto_print' => ['nullable', 'boolean'],
            'printer_print_logo' => ['nullable', 'boolean'],

            // MSG91 WhatsApp
            'msg91_enabled' => ['nullable', 'boolean'],
            'msg91_send_for_non_event' => ['nullable', 'boolean'],
            'msg91_auth_key' => ['nullable', 'string', 'max:200'],
            'msg91_integrated_number' => ['nullable', 'string', 'regex:/^[0-9+\-\s]{10,20}$/'],
            'msg91_template_name' => ['nullable', 'string', 'max:100'],
            'msg91_template_language' => ['nullable', 'string', 'max:20'],
            'msg91_namespace' => ['nullable', 'string', 'max:150'],
            'msg91_default_country_code' => ['nullable', 'string', 'regex:/^[0-9]{1,4}$/'],
            'msg91_body_1' => $templateFieldRule,
            'msg91_body_2' => $templateFieldRule,
            'msg91_body_3' => $templateFieldRule,
            'msg91_body_4' => $templateFieldRule,
            'msg91_body_5' => $templateFieldRule,
            'msg91_body_6' => $templateFieldRule,
        ]);

        $validated['printer_connection'] = match ($validated['printer_driver']) {
            'auto' => 'auto',
            'windows_usb' => 'usb',
            'stall_browser' => 'browser',
            'network' => 'network',
            default => 'log',
        };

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
            'printer' => ['printer_driver', 'printer_name', 'printer_connection', 'printer_ip', 'printer_port', 'printer_paper_width'],
        ];

        foreach ($plainMap as $group => $keys) {
            foreach ($keys as $key) {
                $this->settings->set($key, $validated[$key] ?? null, $group);
            }
        }

        // Boolean toggles
        $this->settings->set('printer_auto_print', $request->boolean('printer_auto_print') ? '1' : '0', 'printer');
        $this->settings->set('printer_print_logo', $request->boolean('printer_print_logo') ? '1' : '0', 'printer');

        // MSG91 WhatsApp settings (persisted only when submitted; auth key is encrypted at rest)
        $msg91PlainKeys = [
            'msg91_integrated_number',
            'msg91_template_name',
            'msg91_template_language',
            'msg91_namespace',
            'msg91_default_country_code',
            'msg91_body_1',
            'msg91_body_2',
            'msg91_body_3',
            'msg91_body_4',
            'msg91_body_5',
            'msg91_body_6',
        ];

        foreach ($msg91PlainKeys as $key) {
            if ($request->has($key)) {
                $val = $validated[$key] ?? null;
                if ($key === 'msg91_integrated_number' && is_string($val)) {
                    $val = preg_replace('/\D+/', '', $val) ?? '';
                }
                $this->settings->set($key, $val, 'whatsapp');
            }
        }

        if ($request->has('msg91_enabled')) {
            $this->settings->set('msg91_enabled', $request->boolean('msg91_enabled') ? '1' : '0', 'whatsapp');
        }

        if ($request->has('msg91_send_for_non_event')) {
            $this->settings->set('msg91_send_for_non_event', $request->boolean('msg91_send_for_non_event') ? '1' : '0', 'whatsapp');
        }

        $newAuthKey = trim((string) ($validated['msg91_auth_key'] ?? ''));
        if ($newAuthKey !== '') {
            $this->settings->set('msg91_auth_key', $newAuthKey, 'whatsapp', true, true);
        }

        return back()->with('success', 'Settings saved securely.');
    }
}
