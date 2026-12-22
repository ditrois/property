<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesCarUnit extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['source_snapshot' => 'array', 'protected' => 'boolean', 'version' => 'integer',
            'last_seen_at' => 'immutable_datetime', 'source_changed_at' => 'immutable_datetime'];
    }

    public function listings(): HasMany
    {
        return $this->hasMany(SalesCarListing::class, 'unit_id');
    }
}
