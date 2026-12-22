<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesCarDealer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['source_approved' => 'boolean', 'sync_receipt' => 'array', 'approved_at' => 'immutable_datetime',
            'last_attempt_at' => 'immutable_datetime', 'last_success_at' => 'immutable_datetime', 'version' => 'integer'];
    }
}
