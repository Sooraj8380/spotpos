<?php

namespace App\Http\Requests\Admin;

use App\Models\Event;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawAddress = $this->input('address');
        $address = is_string($rawAddress)
            ? trim(str_replace(["\r\n", "\r"], "\n", $rawAddress))
            : '';

        $rawDetails = $this->input('details');
        $details = null;
        if (is_string($rawDetails)) {
            $normalized = trim(str_replace(["\r\n", "\r"], "\n", $rawDetails));
            $details = $normalized !== '' ? $normalized : null;
        }

        $rawPrefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim((string) $this->input('token_prefix', ''))) ?? '');

        $this->merge([
            'name' => trim((string) $this->input('name', '')),
            'place' => trim((string) $this->input('place', '')),
            'address' => $address,
            'phone_number' => trim((string) $this->input('phone_number', '')),
            'details' => $details,
            'token_prefix' => $rawPrefix !== '' ? substr($rawPrefix, 0, 10) : null,
            'printer_mode' => (string) $this->input('printer_mode', Event::PRINTER_MODE_STALL_BROWSER),
            'printer_name' => trim((string) $this->input('printer_name', '')) ?: null,
            'printer_ip' => trim((string) $this->input('printer_ip', '')) ?: null,
            'printer_port' => (int) ($this->input('printer_port') ?: 9100),
            'printer_paper_width' => (int) ($this->input('printer_paper_width') ?: 80),
            'printer_auto_print' => $this->has('printer_auto_print') ? $this->boolean('printer_auto_print') : true,
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : true,
            'product_ids' => is_array($this->input('product_ids')) ? array_values(array_unique($this->input('product_ids'))) : [],
            'product_stock_statuses' => is_array($this->input('product_stock_statuses')) ? $this->input('product_stock_statuses') : [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:80'],
            'place' => ['bail', 'required', 'string', 'max:150'],
            'address' => ['bail', 'required', 'string', 'max:150'],
            'phone_number' => [
                'bail',
                'required',
                'string',
                'regex:/^[0-9]+$/',
                'min:10',
                'max:12',
            ],
            'details' => ['nullable', 'string', 'max:150'],
            'token_prefix' => ['nullable', 'string', 'alpha_num', 'max:10'],
            'printer_mode' => ['required', Rule::in(array_keys(Event::PRINTER_MODES))],
            'printer_name' => ['nullable', 'string', 'max:100'],
            'printer_ip' => ['nullable', 'required_if:printer_mode,network', 'ip', 'max:45'],
            'printer_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'printer_paper_width' => ['required', Rule::in([58, 80])],
            'printer_auto_print' => ['boolean'],
            'is_active' => ['boolean'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', Rule::exists('products', 'id')],
            'product_stock_statuses' => ['nullable', 'array'],
            'product_stock_statuses.*' => ['string', Rule::in([Product::STOCK_IN_STOCK, Product::STOCK_OUT_OF_STOCK])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Event name is required.',
            'name.max' => 'Event name must not exceed 80 characters.',
            'place.required' => 'Event place is required.',
            'place.max' => 'Event place must not exceed 150 characters.',
            'address.required' => 'Event address is required.',
            'address.max' => 'Event address must not exceed 150 characters.',
            'phone_number.required' => 'Phone number is required.',
            'phone_number.regex' => 'Phone number must contain only digits.',
            'phone_number.min' => 'Phone number must be at least 10 digits.',
            'phone_number.max' => 'Phone number must not exceed 12 digits.',
            'details.max' => 'Event details must not exceed 150 characters.',
        ];
    }
}
