<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['ticket_id', 'user_id', 'event', 'properties'])]
class TicketEvent extends Model
{
    protected function casts(): array
    {
        return ['properties' => 'array'];
    }
}
