<?php

use App\Services\PropertyDecimalSlugRepair;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(PropertyDecimalSlugRepair::class)->run(apply: true);
    }

    public function down(): void
    {
        // Keep canonical URLs stable on rollback; do not discard repaired URLs.
    }
};
