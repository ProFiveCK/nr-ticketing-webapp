<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'email', 'description', 'active'])]
class Department extends Model
{
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(DepartmentMembership::class);
    }

    public function agents(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'department_memberships')
            ->withPivot('access_level')
            ->withTimestamps();
    }
}
