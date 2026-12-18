<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_MANAGER = 'manager';
    public const ROLE_STAFF = 'staff';
    public const ROLE_CUSTOMER = 'customer';

    public const ADMIN_ROLES = [
        self::ROLE_ADMIN => 'Super Admin',
        self::ROLE_MANAGER => 'Operations Manager',
        self::ROLE_STAFF => 'Stall Handler (City/Event Scoped)',
    ];

    public const MAX_FAILED_LOGIN_ATTEMPTS = 5;
    public const LOCKOUT_MINUTES = 15;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'password_changed_at',
        'role',
        'is_admin',
        'is_active',
        'phone',
        'last_login_at',
        'failed_login_attempts',
        'locked_until',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password_changed_at' => 'datetime',
        'last_login_at' => 'datetime',
        'locked_until' => 'datetime',
        'failed_login_attempts' => 'integer',
        'is_admin' => 'boolean',
        'is_active' => 'boolean',
        'password' => 'hashed',
    ];

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            $user->name = preg_replace('/\s+/', ' ', trim((string) $user->name));
            $user->email = mb_strtolower(trim((string) $user->email), 'UTF-8');

            if ($user->phone !== null) {
                $trimmedPhone = trim((string) $user->phone);
                $user->phone = $trimmedPhone !== '' ? $trimmedPhone : null;
            }

            $validator = Validator::make([
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
            ], [
                'name' => ['required', 'string', 'min:2', 'max:50'],
                'email' => ['required', 'string', 'email:rfc,filter', 'max:50'],
                'phone' => ['nullable', 'string', 'min:7', 'max:25', 'regex:/^\+?[0-9\s\-()]{7,25}$/'],
                'role' => ['required', 'in:admin,manager,staff,customer'],
            ]);

            if ($validator->fails()) {
                throw new ValidationException($validator);
            }
        });
    }

    public function events(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_user')
            ->withPivot(['is_active', 'assigned_at', 'unassigned_at'])
            ->withTimestamps();
    }

    public function activeAssignedEvents(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->events()
            ->wherePivot('is_active', true)
            ->where('events.is_active', true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->is_active && ($this->is_admin || in_array($this->role, [self::ROLE_ADMIN, self::ROLE_MANAGER], true));
    }

    public function isStrictSuperAdmin(): bool
    {
        return $this->is_active && ($this->is_admin || $this->role === self::ROLE_ADMIN);
    }

    public function isStallHandler(): bool
    {
        return $this->is_active && ! $this->isSuperAdmin() && $this->role === self::ROLE_STAFF;
    }

    /**
     * Event IDs accessible to a Stall Handler (via active pivot assignment).
     *
     * @return array<int, int>
     */
    public function accessibleEventIds(bool $activeEventsOnly = false): array
    {
        if ($this->isSuperAdmin()) {
            return Event::query()
                ->when($activeEventsOnly, fn ($q) => $q->where('is_active', true))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        if (! $this->isStallHandler()) {
            return [];
        }

        return $this->events()
            ->wherePivot('is_active', true)
            ->when($activeEventsOnly, fn ($q) => $q->where('events.is_active', true))
            ->pluck('events.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function canAccessEvent(?int $eventId, bool $activeEventsOnly = false): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($eventId === null) {
            return false;
        }

        return in_array($eventId, $this->accessibleEventIds($activeEventsOnly), true);
    }

    public function canAccessAdminPanel(): bool
    {
        return $this->is_active && ($this->is_admin || in_array($this->role, ['admin', 'manager', 'staff'], true));
    }

    public function isLockedOut(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function lockoutRemainingSeconds(): int
    {
        if (! $this->isLockedOut()) {
            return 0;
        }

        return max(1, (int) now()->diffInSeconds($this->locked_until, false));
    }

    public function recordFailedLogin(): void
    {
        // Reset prior attempt counter once an earlier lockout window has expired.
        $baseAttempts = ($this->locked_until !== null && $this->locked_until->isPast())
            ? 0
            : (int) $this->failed_login_attempts;

        $attempts = $baseAttempts + 1;
        $attributes = [
            'failed_login_attempts' => $attempts,
            'locked_until' => null,
        ];

        if ($attempts >= self::MAX_FAILED_LOGIN_ATTEMPTS) {
            $attributes['locked_until'] = now()->addMinutes(self::LOCKOUT_MINUTES);
        }

        $this->forceFill($attributes)->saveQuietly();
    }

    public function clearFailedLogins(): void
    {
        $this->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
        ])->saveQuietly();
    }
}
