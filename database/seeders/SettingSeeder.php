<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            // Shop settings
            ['key' => 'shop_name', 'value' => 'SpotPOS Cafe & Bistro', 'group' => 'shop', 'is_encrypted' => false, 'is_sensitive' => false],
            ['key' => 'shop_logo', 'value' => null, 'group' => 'shop', 'is_encrypted' => false, 'is_sensitive' => false],
            ['key' => 'shop_banner', 'value' => null, 'group' => 'shop', 'is_encrypted' => false, 'is_sensitive' => false],
            ['key' => 'shop_contact_number', 'value' => '+91 98765 43210', 'group' => 'shop', 'is_encrypted' => false, 'is_sensitive' => false],
            ['key' => 'shop_email', 'value' => 'orders@spotpos.local', 'group' => 'shop', 'is_encrypted' => false, 'is_sensitive' => false],
            ['key' => 'shop_address', 'value' => '123 MG Road, Indiranagar, Bengaluru - 560038', 'group' => 'shop', 'is_encrypted' => false, 'is_sensitive' => false],
            ['key' => 'currency_symbol', 'value' => '₹', 'group' => 'shop', 'is_encrypted' => false, 'is_sensitive' => false],

            // GST settings
            ['key' => 'gstin', 'value' => '29ABCDE1234F1Z5', 'group' => 'gst', 'is_encrypted' => false, 'is_sensitive' => false],

            // Razorpay settings (sensitive keys default empty, fall back to .env)
            ['key' => 'razorpay_mode', 'value' => 'test', 'group' => 'razorpay', 'is_encrypted' => false, 'is_sensitive' => false],
            ['key' => 'razorpay_key_id', 'value' => null, 'group' => 'razorpay', 'is_encrypted' => true, 'is_sensitive' => true],
            ['key' => 'razorpay_key_secret', 'value' => null, 'group' => 'razorpay', 'is_encrypted' => true, 'is_sensitive' => true],
            ['key' => 'razorpay_webhook_secret', 'value' => null, 'group' => 'razorpay', 'is_encrypted' => true, 'is_sensitive' => true],

            // Printer settings
            ['key' => 'printer_driver', 'value' => 'log', 'group' => 'printer', 'is_encrypted' => false, 'is_sensitive' => false],
            ['key' => 'printer_name', 'value' => 'POS-80 Thermal', 'group' => 'printer', 'is_encrypted' => false, 'is_sensitive' => false],
            ['key' => 'printer_connection', 'value' => 'network', 'group' => 'printer', 'is_encrypted' => false, 'is_sensitive' => false],
            ['key' => 'printer_ip', 'value' => '192.168.1.100', 'group' => 'printer', 'is_encrypted' => false, 'is_sensitive' => false],
            ['key' => 'printer_port', 'value' => '9100', 'group' => 'printer', 'is_encrypted' => false, 'is_sensitive' => false],
            ['key' => 'printer_paper_width', 'value' => '80', 'group' => 'printer', 'is_encrypted' => false, 'is_sensitive' => false],
            ['key' => 'printer_auto_print', 'value' => '0', 'group' => 'printer', 'is_encrypted' => false, 'is_sensitive' => false],
        ];

        foreach ($defaults as $row) {
            Setting::updateOrCreate(['key' => $row['key']], $row);
        }
    }
}
