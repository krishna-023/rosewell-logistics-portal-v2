<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conversation extends Model
{
    protected $fillable = [
        'driver_user_id',
        'dispatch_load_id',
        'started_by_user_id',
        'conversation_key',
        'subject',
        'last_message_at',
        'closed_at',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'closed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_user_id');
    }

    public function dispatchLoad(): BelongsTo
    {
        return $this->belongsTo(
            DispatchLoad::class,
            'dispatch_load_id'
        );
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'started_by_user_id'
        );
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    // Retrieve the most recent message in this conversation.
    public function lastMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }
}