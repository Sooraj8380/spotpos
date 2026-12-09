<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $name = trim((string) $this->input('name', ''));

        $rawDescription = $this->input('description');
        $description = null;
        if (is_string($rawDescription)) {
            // Normalize CRLF/CR to LF so server-side length matches HTML maxlength="200".
            $normalized = trim(str_replace(["\r\n", "\r"], "\n", $rawDescription));
            $description = $normalized !== '' ? $normalized : null;
        }

        $this->merge([
            'name' => $name,
            'description' => $description,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:100'],
            'image' => [
                'bail',
                'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:5120',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof UploadedFile || ! $value->isValid()) {
                        return;
                    }

                    $allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
                    $imageInfo = @getimagesize($value->getRealPath());

                    if (
                        $imageInfo === false
                        || ! in_array($imageInfo[2] ?? null, $allowedTypes, true)
                        || ($imageInfo[0] ?? 0) <= 0
                        || ($imageInfo[1] ?? 0) <= 0
                    ) {
                        $fail('The uploaded file must be a valid JPG, JPEG, PNG, or WEBP image.');
                    }
                },
            ],
            'price' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'gst_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'discount_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string', 'max:200'],
            'stock_status' => ['required', Rule::in([Product::STOCK_IN_STOCK, Product::STOCK_OUT_OF_STOCK])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'remove_image' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Product name is required.',
            'name.max' => 'Product name must not exceed 100 characters.',
            'description.max' => 'Product description must not exceed 200 characters.',
            'image.uploaded' => 'Product image failed to upload. Please choose a valid image up to 5 MB.',
            'image.file' => 'Please upload a valid image file.',
            'image.image' => 'Only image files (JPG, JPEG, PNG, or WEBP) are allowed.',
            'image.mimes' => 'Only JPG, JPEG, PNG, or WEBP images are allowed.',
            'image.mimetypes' => 'Only JPG, JPEG, PNG, or WEBP images are allowed.',
            'image.max' => 'Product image size must not exceed 5 MB.',
        ];
    }
}
