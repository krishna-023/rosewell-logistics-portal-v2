<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DriverProfile extends Model
{
    protected $fillable = [
        'user_id', 'driver_name', 'phone_e164', 'whatsapp_phone_e164',
        'sms_opt_in', 'whatsapp_opt_in', 'active',
    ];

    protected function casts(): array
    {
        return [
            'sms_opt_in' => 'boolean',
            'whatsapp_opt_in' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'driver_user_id', 'user_id');
    }

    public function loads(): HasMany
    {
        return $this->hasMany(DispatchLoad::class, 'driver_profile_id');
    }
}
