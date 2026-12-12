<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class FieldTeam extends Model
{
    protected $fillable = ['name', 'archived_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function technicians(): BelongsToMany
    {
        return $this->belongsToMany(FieldTechnician::class, 'field_team_technician');
    }
}
