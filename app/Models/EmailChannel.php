<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'name',
    'host',
    'port',
    'encryption',
    'username',
    'password',
    'mailbox',
    'processed_mailbox',
    'department_id',
    'help_topic_id',
    'mark_seen',
    'active',
    'last_tested_at',
    'last_test_status',
    'last_test_message',
    'last_polled_at',
])]
class EmailChannel extends Model
{
    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'mark_seen' => 'boolean',
            'active' => 'boolean',
            'last_tested_at' => 'datetime',
            'last_polled_at' => 'datetime',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function helpTopic(): BelongsTo
    {
        return $this->belongsTo(HelpTopic::class);
    }
}
