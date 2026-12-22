<?php

namespace App\Models;

use App\Services\RecurringIssues\RecurringStateStorage;
use Illuminate\Database\Eloquent\Model;

class RecurringIssueState extends Model
{
    protected $fillable = ['key', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    public function getPayloadAttribute(?string $value): ?array
    {
        return app(RecurringStateStorage::class)->decode($value);
    }

    public function setPayloadAttribute(array $value): void
    {
        $this->attributes['payload'] = app(RecurringStateStorage::class)->encode($value);
    }
}
