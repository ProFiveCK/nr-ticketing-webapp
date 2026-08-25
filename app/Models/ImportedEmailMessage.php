<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'email_channel_id',
    'ticket_id',
    'provider_uid',
    'message_id',
    'action',
    'subject',
    'received_at',
])]
class ImportedEmailMessage extends Model
{
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
        ];
    }

    public function emailChannel(): BelongsTo
    {
        return $this->belongsTo(EmailChannel::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
