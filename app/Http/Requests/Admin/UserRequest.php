<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Rules\StrongAdminPassword;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => preg_replace('/\s+/', ' ', trim((string) $this->input('name', ''))),
            'email' => mb_strtolower(trim((string) $this->input('email', '')), 'UTF-8'),
            'phone' => trim((string) $this->input('phone', '')) ?: null,
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : false,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User|null $editingUser */
        $editingUser = $this->route('user');
        $isCreate = $editingUser === null;
        $name = (string) $this->input('name', '');
        $email = (string) $this->input('email', '');

        $passwordRules = $isCreate
            ? ['required', 'string', 'confirmed', new StrongAdminPassword($name, $email)]
            : ['nullable', 'string', 'confirmed', new StrongAdminPassword($name, $email)];

        return [
            'name' => ['required', 'string', 'min:2', 'max:50'],
            'email' => [
                'required',
                'string',
                'email:rfc,filter',
                'max:50',
                Rule::unique('users', 'email')->ignore($editingUser?->id),
            ],
            'phone' => ['nullable', 'string', 'min:7', 'max:25', 'regex:/^\+?[0-9\s\-()]{7,25}$/'],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_MANAGER, User::ROLE_STAFF])],
            'is_active' => ['boolean'],
            'password' => $passwordRules,
            'event_ids' => ['nullable', 'array'],
            'event_ids.*' => ['integer', 'exists:events,id'],
        ];
    }
}
