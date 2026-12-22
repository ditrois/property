<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesCarListing extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['protected' => 'boolean', 'version' => 'integer', 'applied_snapshot' => 'array',
            'submitted_at' => 'immutable_datetime', 'observed_at' => 'immutable_datetime',
            'owner_verified_at' => 'immutable_datetime', 'buyer_verified_at' => 'immutable_datetime',
            'last_negative_at' => 'immutable_datetime'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SalesCarUnit::class, 'unit_id');
    }
}
