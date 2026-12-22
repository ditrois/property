<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PropertyStatusReminderIssue extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['members' => 'array', 'warned_at' => 'datetime', 'comment_attempted_at' => 'datetime', 'closed_at' => 'datetime'];
    }
}
