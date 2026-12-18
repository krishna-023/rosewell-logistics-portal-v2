<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageDeliveryAttempt extends Model
{
    protected $fillable = [
        'message_id', 'channel', 'status', 'provider_message_id', 'error_message', 'metadata',
    ];
    protected function casts(): array { return ['metadata' => 'array']; }
    public function message(): BelongsTo { return $this->belongsTo(Message::class); }
}
