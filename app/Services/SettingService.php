<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

class SettingService
{
    private const CACHE_KEY = 'spotpos.settings.all';

    public function allRaw(): array
    {
        return Cache::remember(self::CACHE_KEY, 3600, function () {
            $rows = Setting::query()->get();
            $result = [];

            foreach ($rows as $row) {
                $value = $row->value;
                if ($row->is_encrypted && $value !== null && $value !== '') {
                    try {
                        $value = Crypt::decryptString($value);
                    } catch (Throwable) {
                        $value = null;
                    }
                }
                $result[$row->key] = $value;
            }

            return $result;
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->allRaw();

        if (array_key_exists($key, $all) && $all[$key] !== null && $all[$key] !== '') {
            return $all[$key];
        }

        return $this->envFallback($key, $default);
    }

    public function set(
        string $key,
        mixed $value,
        string $group = 'general',
        bool $isEncrypted = false,
        bool $isSensitive = false
    ): void {
        $stored = $value;
        if ($isEncrypted && $value !== null && $value !== '') {
            $stored = Crypt::encryptString((string) $value);
        }

        Setting::updateOrCreate(
            ['key' => $key],
            [
                'value' => $stored === '' ? null : $stored,
                'group' => $group,
                'is_encrypted' => $isEncrypted,
                'is_sensitive' => $isSensitive,
            ]
        );

        $this->clearCache();
    }

    public function allForDisplay(): array
    {
        $rows = Setting::query()->get();
        $display = [];

        foreach ($rows as $row) {
            $plain = $this->get($row->key);
            if ($row->is_sensitive) {
                $display[$row->key] = [
                    'has_value' => ! empty($plain),
                    'masked' => $this->maskValue((string) ($plain ?? '')),
                ];
            } else {
                $display[$row->key] = $plain;
            }
        }

        return $display;
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function ensureStallPrintAgentKey(): string
    {
        $key = trim((string) ($this->get('stall_print_agent_secret', '') ?: config('services.stall_print.secret', '')));
        if ($key === '') {
            $key = Str::random(40);
            $this->set('stall_print_agent_secret', $key, 'printer', true, true);
        }

        return $key;
    }

    private function maskValue(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $len = strlen($value);
        if ($len <= 4) {
            return str_repeat('•', $len);
        }

        return str_repeat('•', min(12, $len - 4)) . substr($value, -4);
    }

    private function envFallback(string $key, mixed $default): mixed
    {
        return match ($key) {
            'printer_driver' => config('services.printer.driver', $default),
            'printer_name' => config('services.printer.name', $default),
            'printer_connection' => config('services.printer.connection', $default),
            'printer_ip' => config('services.printer.ip', $default),
            'printer_port' => config('services.printer.port', $default),
            'printer_paper_width' => config('services.printer.paper_width', $default),
            'printer_auto_print' => config('services.printer.auto_print', $default),
            'msg91_enabled' => config('services.msg91.enabled', $default),
            'msg91_auth_key' => config('services.msg91.auth_key', $default),
            'msg91_integrated_number' => config('services.msg91.integrated_number', $default),
            'msg91_template_name' => config('services.msg91.template_name', $default),
            'msg91_template_language' => config('services.msg91.template_language', $default),
            'msg91_namespace' => config('services.msg91.namespace', $default),
            'msg91_default_country_code' => config('services.msg91.default_country_code', $default),
            'msg91_send_for_non_event' => config('services.msg91.send_for_non_event', $default),
            'msg91_body_1' => config('services.msg91.body_fields.body_1', $default),
            'msg91_body_2' => config('services.msg91.body_fields.body_2', $default),
            'msg91_body_3' => config('services.msg91.body_fields.body_3', $default),
            'msg91_body_4' => config('services.msg91.body_fields.body_4', $default),
            'msg91_body_5' => config('services.msg91.body_fields.body_5', $default),
            'msg91_body_6' => config('services.msg91.body_fields.body_6', $default),
            default => $default,
        };
    }
}
