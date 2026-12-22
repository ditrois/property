<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class IssueCompletionCheck extends Model
{
    protected $guarded = [];

    // Match the recurring ledger: storage is UTC even though the app is WITA.
    protected function asDateTime($value)
    {
        return is_string($value) ? Carbon::parse($value, 'UTC') : parent::asDateTime($value);
    }

    public function freshTimestamp()
    {
        return Carbon::now('UTC');
    }

    public function fromDateTime($value)
    {
        return empty($value) ? $value : $this->asDateTime($value)->utc()->format($this->getDateFormat());
    }

    protected function casts(): array
    {
        return [
            'closed_at' => 'immutable_datetime',
            'comment_attempted_at' => 'immutable_datetime',
            'reopen_attempted_at' => 'immutable_datetime',
            'attempts' => 'integer',
        ];
    }
}
