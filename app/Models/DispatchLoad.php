<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DispatchLoad extends Model
{
    use SoftDeletes;


    protected static function booted(): void
    {
        static::saving(function (DispatchLoad $load): void {
            // Keep imports and manual load edits linked to a unique active
            // driver profile when the legacy text name matches exactly.
            if ($load->isDirty('driver') || blank($load->driver_profile_id)) {
                $name = trim((string) $load->driver);
                if ($name === '') {
                    $load->driver_profile_id = null;
                    return;
                }

                $matches = DriverProfile::query()
                    ->where('active', true)
                    ->whereRaw('LOWER(TRIM(driver_name)) = ?', [mb_strtolower($name)])
                    ->limit(2)
                    ->pluck('id');

                $load->driver_profile_id = $matches->count() === 1 ? $matches->first() : null;
            }
        });
    }

    public const INVOICE_STATUSES = ['Not invoiced', 'Draft', 'Sent', 'Paid', 'Overdue', 'Disputed', 'Void'];

    /** Normalize a load number for case-insensitive, whitespace-insensitive matching. */
    public static function normalizeLoadNumberKey(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));
        $text = preg_replace('/\s+/u', '', $text) ?? $text;
        $text = mb_strtoupper($text, 'UTF-8');

        return $text === '' ? null : $text;
    }

    /** Keep the stored display value and its unique lookup key in sync. */
    public function setLoadNumberAttribute(mixed $value): void
    {
        $displayValue = trim((string) ($value ?? ''));
        $this->attributes['load_number'] = $displayValue === '' ? null : $displayValue;
        $this->attributes['load_number_key'] = self::normalizeLoadNumberKey($displayValue);
    }

    protected $fillable = [
        'work_day', 'sequence', 'driver', 'driver_profile_id', 'driver_instructions', 'company', 'load_number', 'invoice_number', 'status',
        'pickup', 'delivery', 'amount', 'remarks_amount', 'notes', 'applied_for_payment', 'invoice_status', 'quote_request_id',
    ];

    protected function casts(): array
    {
        return [
            'work_day' => 'date',
            'amount' => 'decimal:2',
            'remarks_amount' => 'decimal:2',
            'applied_for_payment' => 'boolean',
        ];
    }

    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class);
    }

    public function driverProfile(): BelongsTo
    {
        return $this->belongsTo(DriverProfile::class);
    }
}
