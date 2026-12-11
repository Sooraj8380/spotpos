<?php

namespace App\Models;

use App\Support\PublicMedia;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Event extends Model
{
    use HasFactory;

    public const PRINTER_MODE_AUTO = 'auto';
    public const PRINTER_MODE_WINDOWS_USB = 'windows_usb';
    public const PRINTER_MODE_STALL_BROWSER = 'stall_browser';
    public const PRINTER_MODE_NETWORK = 'network';
    public const PRINTER_MODE_LOG = 'log';
    public const PRINTER_MODE_INHERIT_GLOBAL = 'inherit_global';

    public const PRINTER_MODES = [
        self::PRINTER_MODE_AUTO => 'Smart Auto-Print (Local Windows USB / Live Browser & Optional USB Agent)',
        self::PRINTER_MODE_STALL_BROWSER => 'Browser Auto-Print (Zero Setup, Uses Chrome Tab)',
        self::PRINTER_MODE_WINDOWS_USB => 'Windows USB / Raw ESC/POS (Local Direct or Live Connector)',
        self::PRINTER_MODE_NETWORK => 'Direct Network Thermal Printer (IP:9100)',
        self::PRINTER_MODE_LOG => 'Log Only (Testing / Dry Run)',
        self::PRINTER_MODE_INHERIT_GLOBAL => 'Inherit Global Printer Settings',
    ];

    protected $fillable = [
        'code',
        'token_prefix',
        'name',
        'place',
        'address',
        'phone_number',
        'details',
        'qr_payload',
        'qr_code_path',
        'is_active',
        'printer_mode',
        'printer_name',
        'printer_ip',
        'printer_port',
        'printer_paper_width',
        'printer_auto_print',
        'ended_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'printer_port' => 'integer',
        'printer_paper_width' => 'integer',
        'printer_auto_print' => 'boolean',
        'ended_at' => 'datetime',
    ];

    protected $hidden = [
        'print_agent_key',
    ];

    protected static function booted(): void
    {
        static::creating(function (Event $event): void {
            if (trim((string) $event->print_agent_key) === '') {
                $event->print_agent_key = self::generatePrintAgentKey();
            }
        });
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function tokens(): HasMany
    {
        return $this->hasMany(Token::class);
    }

    public function printerJobs(): HasMany
    {
        return $this->hasMany(PrinterJob::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_user')
            ->withPivot(['is_active', 'assigned_at', 'unassigned_at'])
            ->withTimestamps();
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'event_product')
            ->withPivot(['stock_status'])
            ->withTimestamps()
            ->orderBy('products.sort_order')
            ->orderBy('products.name');
    }

    public function inStockProducts(): BelongsToMany
    {
        return $this->products()->wherePivot('stock_status', Product::STOCK_IN_STOCK);
    }

    public function resolvedTokenPrefix(): string
    {
        $prefix = strtoupper(trim((string) $this->token_prefix));

        return $prefix !== '' ? $prefix : 'TKN';
    }

    public function hasOrders(): bool
    {
        return $this->orders()->exists();
    }

    /**
     * Counts of all linked records that block event deletion.
     *
     * @return array{orders: int, tokens: int, printer_jobs: int, users: int}
     */
    public function linkedDataCounts(): array
    {
        return [
            'orders' => (int) ($this->attributes['orders_count'] ?? $this->orders()->count()),
            'tokens' => (int) ($this->attributes['tokens_count'] ?? $this->tokens()->count()),
            'printer_jobs' => (int) ($this->attributes['printer_jobs_count'] ?? $this->printerJobs()->count()),
            'users' => (int) ($this->attributes['users_count'] ?? $this->users()->count()),
        ];
    }

    public function hasLinkedData(): bool
    {
        $counts = $this->linkedDataCounts();

        return ($counts['orders'] + $counts['tokens'] + $counts['printer_jobs'] + $counts['users']) > 0;
    }

    public function getQrCodeUrlAttribute(): ?string
    {
        $url = PublicMedia::url($this->qr_code_path);
        if (! $url) {
            return null;
        }

        $version = $this->updated_at?->timestamp;

        return $version ? "{$url}?v={$version}" : $url;
    }

    public static function generateUniqueCode(): string
    {
        do {
            $code = 'EVT-' . strtoupper(Str::random(8));
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }

    public static function generatePrintAgentKey(): string
    {
        do {
            $key = Str::random(40);
        } while (self::query()->where('print_agent_key', $key)->exists());

        return $key;
    }

    public function ensurePrintAgentKey(): string
    {
        $current = trim((string) $this->print_agent_key);
        if ($current !== '') {
            return $current;
        }

        $this->print_agent_key = self::generatePrintAgentKey();
        if ($this->exists) {
            $this->saveQuietly();
        }

        return $this->print_agent_key;
    }

    public function matchesPrintAgentKey(?string $provided): bool
    {
        $expected = trim((string) $this->print_agent_key);
        $candidate = trim((string) $provided);

        if ($expected === '' || $candidate === '') {
            return false;
        }

        return hash_equals($expected, $candidate);
    }
}
