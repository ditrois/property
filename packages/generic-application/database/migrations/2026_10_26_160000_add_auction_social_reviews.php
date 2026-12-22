<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auctions', function (Blueprint $table) {
            $table->string('social_review_status')->default('pending')->index();
            $table->foreignId('social_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('social_reviewed_at')->nullable();
            $table->text('social_review_reason')->nullable();
            $table->string('social_review_fingerprint', 64)->nullable();
            $table->string('social_cleanup_status')->nullable()->index();
            $table->timestamp('social_cleanup_checked_at')->nullable();
            $table->text('social_cleanup_error')->nullable();
        });
        Schema::create('auction_social_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('decision');
            $table->text('reason')->nullable();
            $table->string('fingerprint', 64)->nullable();
            $table->timestamps();
        });
        Schema::table('buffer_accounts', fn (Blueprint $table) => $table->string('test_auction_review_fingerprint', 64)->nullable());
        Schema::table('buffer_posts', fn (Blueprint $table) => $table->string('auction_review_fingerprint', 64)->nullable());
        // All legacy rows fail closed, not only the lots never posted before.
        // Leave existing explicit posting exclusions, media and published posts intact.
        DB::table('auctions')->where('status', 'active')->orderBy('id')->chunkById(500, function ($rows) {
            DB::table('auction_social_reviews')->insert($rows->map(fn ($row) => [
                'auction_id' => $row->id, 'decision' => 'pending', 'reason' => 'Verifikasi awal wajib sebelum posting sosial.',
                'created_at' => now(), 'updated_at' => now(),
            ])->all());
        });
        DB::table('buffer_accounts')->whereNotNull('test_auction_id')->update([
            'test_status' => 'failed', 'test_error' => 'Lot perlu persetujuan admin sebelum diposting.',
        ]);
    }

    public function down(): void
    {
        Schema::table('buffer_accounts', fn (Blueprint $table) => $table->dropColumn('test_auction_review_fingerprint'));
        Schema::table('buffer_posts', fn (Blueprint $table) => $table->dropColumn('auction_review_fingerprint'));
        Schema::dropIfExists('auction_social_reviews');
        Schema::table('auctions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('social_reviewed_by');
            $table->dropIndex(['social_review_status']);
            $table->dropIndex(['social_cleanup_status']);
            $table->dropColumn(['social_review_status', 'social_reviewed_at', 'social_review_reason', 'social_review_fingerprint', 'social_cleanup_status', 'social_cleanup_checked_at', 'social_cleanup_error']);
        });
    }
};
