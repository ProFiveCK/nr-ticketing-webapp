<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'response_hours', 'resolution_hours', 'active'])]
class SlaPlan extends Model
{
}
