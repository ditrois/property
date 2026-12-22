<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_status_expiry_notices', function (Blueprint $table) {
            $table->foreignId('property_id')->primary()->constrained()->cascadeOnDelete();
            $table->timestamp('status_basis_at');
            $table->timestamp('warned_at');
            $table->string('issue_url');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_status_expiry_notices');
    }
};
