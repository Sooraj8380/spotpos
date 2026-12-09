<?php

namespace App\Support;

use Illuminate\Support\Str;

class AdminPasswordPolicy
{
    public const MIN_LENGTH = 12;
    public const MAX_LENGTH = 50;

    /**
     * Common weak or predictable passwords/substrings disallowed for admin accounts.
     *
     * @var array<int, string>
     */
    public const FORBIDDEN_FRAGMENTS = [
        'password',
        'passw0rd',
        'admin123',
        'administrator',
        '123456',
        '12345678',
        'qwerty',
        'letmein',
        'welcome',
        'changeme',
        'iloveyou',
        'abc123',
        'spotpos',
        'default',
    ];

    /**
     * Validate a password against all admin security rules.
     * Returns an array of failure messages (empty array if valid).
     *
     * @return array<int, string>
     */
    public static function validate(string $password, ?string $name = null, ?string $email = null): array
    {
        $errors = [];
        $length = mb_strlen($password, 'UTF-8');

        if ($length < self::MIN_LENGTH) {
            $errors[] = 'Password must be at least ' . self::MIN_LENGTH . ' characters long.';
        }

        if ($length > self::MAX_LENGTH) {
            $errors[] = 'Password must not exceed ' . self::MAX_LENGTH . ' characters.';
        }

        if (preg_match('/\s/', $password) === 1) {
            $errors[] = 'Password must not contain spaces or whitespace.';
        }

        if (preg_match('/[A-Z]/', $password) !== 1) {
            $errors[] = 'Password must include at least one uppercase letter (A-Z).';
        }

        if (preg_match('/[a-z]/', $password) !== 1) {
            $errors[] = 'Password must include at least one lowercase letter (a-z).';
        }

        if (preg_match('/[0-9]/', $password) !== 1) {
            $errors[] = 'Password must include at least one number (0-9).';
        }

        if (preg_match('/[^A-Za-z0-9\s]/', $password) !== 1) {
            $errors[] = 'Password must include at least one special character (e.g. !@#$%^&*).';
        }

        if (preg_match('/(.)\1\1/u', $password) === 1) {
            $errors[] = 'Password must not contain 3 or more identical characters in a row.';
        }

        $lowerPassword = Str::lower($password);

        foreach (self::FORBIDDEN_FRAGMENTS as $fragment) {
            if (str_contains($lowerPassword, $fragment)) {
                $errors[] = 'Password cannot contain common or predictable words (such as "' . $fragment . '").';
                break;
            }
        }

        if ($email !== null && str_contains($email, '@')) {
            $localPart = Str::lower(trim(explode('@', $email)[0]));
            if (mb_strlen($localPart, 'UTF-8') >= 3 && str_contains($lowerPassword, $localPart)) {
                $errors[] = 'Password must not contain your email username.';
            }
        }

        if ($name !== null && trim($name) !== '') {
            $tokens = preg_split('/[\s.\'-]+/', Str::lower(trim($name))) ?: [];
            foreach ($tokens as $token) {
                if (mb_strlen($token, 'UTF-8') >= 3 && str_contains($lowerPassword, $token)) {
                    $errors[] = 'Password must not contain parts of your name.';
                    break;
                }
            }
        }

        return $errors;
    }

    /**
     * Policy metadata exposed to client-side validation scripts.
     *
     * @return array<string, mixed>
     */
    public static function clientConfig(): array
    {
        return [
            'minLength' => self::MIN_LENGTH,
            'maxLength' => self::MAX_LENGTH,
            'forbiddenFragments' => self::FORBIDDEN_FRAGMENTS,
        ];
    }
}
