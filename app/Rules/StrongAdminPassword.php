<?php

namespace App\Rules;

use App\Support\AdminPasswordPolicy;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class StrongAdminPassword implements ValidationRule
{
    public function __construct(
        private readonly ?string $name = null,
        private readonly ?string $email = null,
    ) {
    }

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The password must be a valid string.');
            return;
        }

        $errors = AdminPasswordPolicy::validate($value, $this->name, $this->email);

        if ($errors !== []) {
            $fail($errors[0]);
        }
    }
}
