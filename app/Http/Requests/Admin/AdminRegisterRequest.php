<?php

namespace App\Http\Requests\Admin;

use App\Rules\StrongAdminPassword;
use Illuminate\Foundation\Http\FormRequest;

class AdminRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $name = preg_replace('/\s+/', ' ', trim((string) $this->input('name', '')));
        $email = mb_strtolower(trim((string) $this->input('email', '')), 'UTF-8');
        $phone = trim((string) $this->input('phone', ''));

        $this->merge([
            'name' => $name,
            'email' => $email,
            'phone' => $phone !== '' ? $phone : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:50',
                "regex:/^[\\p{L}][\\p{L}\\s.'-]{1,49}$/u",
            ],
            'email' => [
                'required',
                'string',
                'email:rfc,filter',
                'max:50',
                'unique:users,email',
            ],
            'phone' => [
                'nullable',
                'string',
                'min:7',
                'max:25',
                'regex:/^\+?[0-9\s\-()]{7,25}$/',
            ],
            'password' => [
                'required',
                'string',
                'confirmed',
                new StrongAdminPassword(
                    name: is_string($this->input('name')) ? $this->input('name') : null,
                    email: is_string($this->input('email')) ? $this->input('email') : null,
                ),
            ],
            'password_confirmation' => [
                'required',
                'string',
                'max:50',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Full name is required.',
            'name.min' => 'Full name must be at least 2 characters.',
            'name.max' => 'Full name must not exceed 50 characters.',
            'name.regex' => 'Full name must start with a letter and only contain letters, spaces, dots, apostrophes, or hyphens.',
            'email.required' => 'Email address is required.',
            'email.email' => 'Please enter a valid email address.',
            'email.max' => 'Email address must not exceed 50 characters.',
            'email.unique' => 'An account with this email address is already registered.',
            'phone.min' => 'Phone number must be at least 7 characters.',
            'phone.max' => 'Phone number must not exceed 25 characters.',
            'phone.regex' => 'Phone number may only contain digits, spaces, hyphens, parentheses, and an optional leading +.',
            'password.required' => 'Password is required.',
            'password.confirmed' => 'Password confirmation does not match.',
            'password_confirmation.required' => 'Please confirm your password.',
        ];
    }
}
