<?php

namespace App\Models;

use App\Services\PostingFailureReporter;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BufferAccount extends Model
{
    use HasFactory;

    public const TEST_STATUS_IDLE = 'idle';

    public const TEST_STATUS_GENERATING = 'generating';

    public const TEST_STATUS_READY = 'ready';

    public const TEST_STATUS_FAILED = 'failed';

    public const TEST_STATUS_LOKER_SUBMITTED = 'loker_submitted';

       
                                                                               
                                                                
                                                                                
       
    public const SERATUS_ART_NAME = 'Seratus Art';

       
                                                                               
                                                                               
       
    public const PRODUCT_JASA_PENGUKURAN = 'jasa_pengukuran';

    public const PRODUCT_PATOK_BPN = 'patok_bpn';

    public const PRODUCT_JASA_KONTRAKTOR = 'jasa_kontraktor';

       
                                                                             
                                                                            
                                                                               
                                                                            
       
    public const PRODUCT_SOSMED_KOS = 'sosmed_kos';

       
                                                                           
                                                                                
       
    public const PRODUCT_JASA_DRONE = 'jasa_drone';

       
                                                                             
                                                 
       
    public const PRODUCT_MASTER_CPNS = 'master_cpns';

       
                                                                                
                                                                                 
                                                       
       
    public const PRODUCT_LELANG = 'lelang';

    public const PRODUCT_LOKER_GIANYAR = 'loker_gianyar';

    protected $fillable = [
        'user_id',
        'name',
        'access_token',
        'organization_id',
        'channel_ids',
        'whatsapp_number',
        'watermark_text',
        'hide_price',
        'audio_category',
        'promote_jasa_pengukuran',
        'promote_patok_bpn',
        'promote_jasa_kontraktor',
        'promote_sosmed_kos',
        'sosmed_kos_json',
        'promote_jasa_drone',
        'jasa_drone_json',
        'promote_master_cpns',
        'promote_loker_gianyar',
        'promote_lelang',
        'master_cpns_json',
        'posts_per_day',
        'is_active',
        'connected_at',
        'api_quota_state',
        'test_status',
        'test_property_id',
        'test_auction_id',
        'test_auction_review_fingerprint',
        'test_product_kind',
        'test_video_s3_key',
        'test_image_url',
        'test_caption',
        'test_error',
        'test_started_at',
        'test_loker_preview',
    ];

    protected $casts = [
        'access_token' => 'encrypted',
        'channel_ids' => AsArrayObject::class,
        'posts_per_day' => 'integer',
        'is_active' => 'boolean',
        'hide_price' => 'boolean',
        'promote_jasa_pengukuran' => 'boolean',
        'promote_patok_bpn' => 'boolean',
        'promote_jasa_kontraktor' => 'boolean',
        'promote_sosmed_kos' => 'boolean',
        'promote_jasa_drone' => 'boolean',
        'promote_master_cpns' => 'boolean',
        'promote_loker_gianyar' => 'boolean',
        'promote_lelang' => 'boolean',
        'connected_at' => 'datetime',
        'api_quota_state' => 'array',
        'test_started_at' => 'datetime',
        'test_loker_preview' => 'array',
    ];

    protected $hidden = [
        'access_token',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function testProperty(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'test_property_id');
    }

       
                                                
      
                                                                                
                                                                         
                                                   
       
    public function testAuction(): BelongsTo
    {
        return $this->belongsTo(Auction::class, 'test_auction_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

       
                                                                          
                                                                               
                                   
       
    public function isSeratusArt(): bool
    {
        return mb_strtolower(trim((string) $this->name)) === mb_strtolower(self::SERATUS_ART_NAME);
    }

       
                                                                            
                                                           
      
                                 
       
    public function getSelectedChannelIds(): array
    {
        $value = $this->channel_ids;
        if ($value === null) {
            return [];
        }

        return array_values(array_map('strval', $value->toArray()));
    }

       
                                                                          
                                                                            
       
    public function clearTestState(): void
    {
        $this->fill([
            'test_status' => self::TEST_STATUS_IDLE,
            'test_property_id' => null,
            'test_auction_id' => null,
            'test_auction_review_fingerprint' => null,
            'test_product_kind' => null,
            'test_video_s3_key' => null,
            'test_image_url' => null,
            'test_caption' => null,
            'test_error' => null,
            'test_started_at' => null,
            'test_loker_preview' => null,
        ])->save();
    }

       
                                                                                 
                                                         
       
    protected static function booted(): void
    {
        static::saving(function (self $account): void {
            if ($account->promote_loker_gianyar) {
                foreach (['promote_sosmed_kos', 'promote_jasa_drone', 'promote_master_cpns', 'promote_lelang',
                    'promote_jasa_pengukuran', 'promote_patok_bpn', 'promote_jasa_kontraktor'] as $flag) {
                    $account->{$flag} = false;
                }
            }
        });
        static::saved(function (self $account): void {
            if ($account->test_status !== self::TEST_STATUS_FAILED || ! $account->wasChanged('test_status')) {
                return;
            }

            app(PostingFailureReporter::class)->report(
                PostingFailureReporter::KIND_VIDEO,
                (string) $account->test_error,
                [
                    'Akun' => $account->name,
                    'Buffer account' => $account->id,
                    'Produk' => $account->test_product_kind,
                    'Lot lelang' => $account->test_auction_id,
                    'Property' => $account->test_property_id,
                    'Waktu' => $account->test_started_at?->toDateTimeString(),
                ],
            );
        });
    }
}
