<?php

namespace App\Filament\Resources\BufferAccounts\Pages;

use App\Filament\Concerns\HasSavedNotification;
use App\Filament\Resources\BufferAccounts\BufferAccountResource;
use App\Jobs\GenerateBufferTestVideo;
use App\Models\Auction;
use App\Models\BufferAccount;
use App\Models\LokerGianyarListing;
use App\Models\Property;
use App\Services\BufferCaptionBuilder;
use App\Services\BufferRateLimit;
use App\Services\BufferService;
use App\Services\BufferVideoReference;
use App\Services\Lelang\AuctionSelector;
use App\Services\Lelang\AuctionTestPosting;
use App\Services\LokerGianyarBufferTest;
use App\Services\OtherProducts\OtherProductContentBuilder;
use App\Services\OtherProducts\OtherProductMediaResolver;
use App\Services\SocialMediaPostMirror;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

   
                                        
  
                                                                        
                                                                          
                                                                         
                              
  
                                                              
                                                                         
                                                                     
                                                                         
              
  
                                                                          
                                              
   
class EditBufferAccount extends EditRecord
{
    use HasSavedNotification;

    protected static string $resource = BufferAccountResource::class;

    protected function getHeaderActions(): array
    {
                                                                               
                                                                                
                                                                              
                                                                        
        return [
            ActionGroup::make([
                $this->generateTestVideoAction(),
                $this->postTestToBufferAction(),
                $this->generateOtherProductAction(BufferAccount::PRODUCT_JASA_PENGUKURAN, 'promote_jasa_pengukuran'),
                $this->postOtherProductAction(BufferAccount::PRODUCT_JASA_PENGUKURAN, 'promote_jasa_pengukuran'),
                $this->generateOtherProductAction(BufferAccount::PRODUCT_PATOK_BPN, 'promote_patok_bpn'),
                $this->postOtherProductAction(BufferAccount::PRODUCT_PATOK_BPN, 'promote_patok_bpn'),
                $this->generateOtherProductAction(BufferAccount::PRODUCT_JASA_KONTRAKTOR, 'promote_jasa_kontraktor'),
                $this->postOtherProductAction(BufferAccount::PRODUCT_JASA_KONTRAKTOR, 'promote_jasa_kontraktor'),
                $this->generateOtherProductAction(BufferAccount::PRODUCT_SOSMED_KOS, 'promote_sosmed_kos'),
                $this->postOtherProductAction(BufferAccount::PRODUCT_SOSMED_KOS, 'promote_sosmed_kos'),
                $this->generateOtherProductAction(BufferAccount::PRODUCT_JASA_DRONE, 'promote_jasa_drone'),
                $this->postOtherProductAction(BufferAccount::PRODUCT_JASA_DRONE, 'promote_jasa_drone'),
                $this->generateOtherProductAction(BufferAccount::PRODUCT_MASTER_CPNS, 'promote_master_cpns'),
                $this->postOtherProductAction(BufferAccount::PRODUCT_MASTER_CPNS, 'promote_master_cpns'),
                $this->generateOtherProductAction(BufferAccount::PRODUCT_LELANG, 'promote_lelang'),
                $this->postOtherProductAction(BufferAccount::PRODUCT_LELANG, 'promote_lelang'),
                $this->generateLokerTestAction(),
                $this->postLokerTestAction(),
                $this->refreshStatusAction(),
                $this->resetTestStateAction(),
            ])
                ->label('Tes & Post')
                ->icon('heroicon-o-paper-airplane')
                ->button(),
            Action::make('verifyQuotaMetadata')
                ->label('Verifikasi metadata kuota (baca-saja)')
                ->visible(fn () => app(BufferRateLimit::class)->canProbeMetadata($this->getRecord()))
                ->requiresConfirmation()
                ->modalHeading('Periksa metadata kuota yang hilang?')
                ->modalDescription('Satu query account baca-saja ke Buffer, tanpa posting, upload atau perubahan akun. Tidak melewati cooldown dengan reset yang sudah diketahui. Probe dibatasi sekali per 15 menit untuk organisasi ini; hasil query bukan bukti publikasi.')
                ->action(function () {
                    try {
                        app(BufferService::class)->authenticate($this->getRecord(), quotaProbe: true);
                        Notification::make()->title('Query selesai; periksa status kuota, bukan status publikasi')->success()->send();
                    } catch (\Throwable $exception) {
                        Notification::make()->title('Hasil verifikasi metadata kuota')->body($exception->getMessage())->warning()->send();
                    }
                }),
            DeleteAction::make(),
        ];
    }

    protected function generateLokerTestAction(): Action
    {
        return Action::make('generate_loker_gianyar')
            ->label('Tes — 1. Generate Video Loker Gianyar')
            ->icon('heroicon-o-film')
            ->visible(fn () => $this->getRecord()->promote_loker_gianyar)
            ->disabled(fn () => $this->isGeneratingActively($this->getRecord()))
            ->modalHeading('Pilih lowongan untuk preview')
            ->modalDescription('Membuat video 60 detik di antrean. Tidak mengirim apa pun ke Buffer.')
            ->schema([
                Select::make('listing_id')
                    ->label('Lowongan')
                    ->options(fn () => LokerGianyarListing::query()->postable()->mediaAvailable()->latest('id')->limit(200)
                        ->get(['id', 'details'])->mapWithKeys(fn ($listing) => [
                            $listing->id => '#'.$listing->id.' · '.Str::limit(Str::before($listing->details, "\n"), 120),
                        ])->all())
                    ->searchable()
                    ->required(),
            ])
            ->action(function (array $data) {
                if ($this->bailIfSyncQueue()) {
                    return;
                }
                try {
                    app(LokerGianyarBufferTest::class)->queuePreview($this->getRecord()->id, (int) $data['listing_id']);
                    $this->getRecord()->refresh();
                    Notification::make()->success()->title('Preview Loker masuk antrean')->body('Klik Refresh Status untuk memeriksa hasil. Tidak ada posting.')->send();
                } catch (\Throwable $error) {
                    Notification::make()->danger()->title('Preview tidak dapat dibuat')->body($error->getMessage())->send();
                }
            });
    }

    protected function postLokerTestAction(): Action
    {
        return Action::make('post_loker_gianyar')
            ->label('Tes — 2. Post Loker ke Buffer')
            ->icon('heroicon-o-paper-airplane')
            ->color('danger')
            ->visible(fn () => $this->getRecord()->promote_loker_gianyar)
            ->disabled(fn () => $this->getRecord()->test_status !== BufferAccount::TEST_STATUS_READY
                || $this->getRecord()->test_product_kind !== BufferAccount::PRODUCT_LOKER_GIANYAR)
            ->requiresConfirmation()
            ->modalHeading('Kirim posting sungguhan ke Buffer?')
            ->modalDescription(fn () => 'Lowongan #'.($this->getRecord()->test_loker_preview['listing_id'] ?? '—')
                .' akan dikirim sekarang ke '.count($this->getRecord()->test_loker_preview['channels'] ?? [])
                .' channel terpilih. Ini bukan draft. Jadwal autopost tidak berubah.')
            ->modalSubmitActionLabel('Kirim ke Buffer sekarang')
            ->schema([Hidden::make('preview_token')])
            ->fillForm(fn () => ['preview_token' => $this->getRecord()->test_loker_preview['token'] ?? null])
            ->action(function (array $data) {
                try {
                    $post = app(LokerGianyarBufferTest::class)->publish($this->getRecord()->id, $data['preview_token'] ?? null, app(BufferService::class));
                    $this->getRecord()->refresh();
                    $ok = $post->successfulChannelCount();
                    $failed = $post->failedChannelCount();
                    $notification = Notification::make()->body('Lihat riwayat Buffer #'.$post->id.'. Preview ini tidak akan dikirim ulang.');
                    if ($ok && ! $failed) {
                        $notification->success()->title("Buffer menerima posting di {$ok} channel")->send();
                    } else {
                        $notification->warning()->persistent()->title("{$ok} channel terkonfirmasi; periksa Buffer sebelum mencoba lagi")->send();
                    }
                } catch (\Throwable $error) {
                    Notification::make()->warning()->title('Tidak dapat mengirim preview Loker')->body($error->getMessage())->send();
                }
            });
    }

       
                                                                            
                                                                            
                                                                        
                                                                       
                                                                        
                  
       
    protected function resetTestStateAction(): Action
    {
        return Action::make('resetTestState')
            ->label('Reset Tes')
            ->icon('heroicon-o-x-circle')
            ->color('gray')
            ->visible(fn () => $this->getRecord()->test_status !== BufferAccount::TEST_STATUS_IDLE)
            ->requiresConfirmation()
            ->modalHeading('Reset status tes ke idle?')
            ->modalDescription(fn () => $this->getRecord()->test_status === BufferAccount::TEST_STATUS_LOKER_SUBMITTED
                ? 'Periksa hasil pengiriman di Buffer sebelum mereset. Reset tidak membatalkan atau menghapus posting di Buffer.'
                : 'Akan menghapus video tes yang sudah di-generate (kalau ada). Tidak akan menghapus video di Buffer kalau sudah di-post.')
            ->action(function () {
                $this->getRecord()->clearTestState();
                Notification::make()
                    ->success()
                    ->title('Status tes di-reset ke idle')
                    ->send();
            });
    }

    protected function refreshStatusAction(): Action
    {
        return Action::make('refreshStatus')
            ->label('Refresh Status')
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->visible(fn () => $this->getRecord()->test_status === BufferAccount::TEST_STATUS_GENERATING)
            ->action(function () {
                                                                            
                                                                          
                                                            
                $status = $this->getRecord()->fresh()->test_status;
                Notification::make()
                    ->title('Status: '.$status)
                    ->info()
                    ->send();
            });
    }

    protected function generateTestVideoAction(): Action
    {
        return Action::make('generateTestVideo')
            ->visible(fn () => ! $this->getRecord()->promote_loker_gianyar)
            ->label(fn () => $this->isGeneratingActively($this->getRecord())
                ? 'Tes — 1. Sedang Generate…'
                : 'Tes — 1. Generate Video')
            ->icon('heroicon-o-film')
            ->color('primary')
                                                                       
                                                                          
                                                                      
            ->disabled(fn () => $this->isGeneratingActively($this->getRecord()))
            ->requiresConfirmation()
            ->modalHeading('Generate video tes?')
            ->modalDescription('Akan dipilih satu properti Published secara acak, lalu video di-generate di background queue (~30 detik). Klik "Refresh Status" setelah beberapa saat untuk cek apakah sudah siap.')
            ->action(function () {
                                                 
                $record = $this->getRecord();

                                                                              
                                                                             
                if ($record->isSeratusArt()) {
                    if ($this->bailIfSyncQueue()) {
                        return;
                    }

                    $record->fill([
                        'test_status' => BufferAccount::TEST_STATUS_GENERATING,
                        'test_property_id' => null,
                        'test_product_kind' => null,
                        'test_video_s3_key' => null,
                        'test_image_url' => null,
                        'test_caption' => null,
                        'test_error' => null,
                        'test_started_at' => now(),
                    ])->save();

                    GenerateBufferTestVideo::dispatch($record->id);

                    Notification::make()
                        ->success()
                        ->title('Video di-generate di background')
                        ->body("Produk Seratus Art dipilih acak. Refresh halaman atau klik 'Refresh Status' setelah ~30 detik.")
                        ->send();

                    return;
                }

                $property = Property::query()
                    ->where('status', 'Published')
                    ->inRandomOrder()
                    ->first();

                if (! $property) {
                    Notification::make()
                        ->danger()
                        ->title('Tidak ada properti Published')
                        ->send();

                    return;
                }

                if ($this->bailIfSyncQueue()) {
                    return;
                }

                                                                           
                                                                         
                                                                  
                $record->fill([
                    'test_status' => BufferAccount::TEST_STATUS_GENERATING,
                    'test_property_id' => $property->id,
                    'test_product_kind' => null,
                    'test_video_s3_key' => null,
                    'test_image_url' => null,
                    'test_caption' => null,
                    'test_error' => null,
                    'test_started_at' => now(),
                ])->save();

                GenerateBufferTestVideo::dispatch($record->id);

                Notification::make()
                    ->success()
                    ->title('Video di-generate di background')
                    ->body("Properti: {$property->title}. Refresh halaman atau klik 'Refresh Status' setelah ~30 detik.")
                    ->send();
            });
    }

    protected function postTestToBufferAction(): Action
    {
        return Action::make('postTestToBuffer')
            ->visible(fn () => ! $this->getRecord()->promote_loker_gianyar)
            ->label('Tes — 2. Post ke Buffer')
            ->icon('heroicon-o-paper-airplane')
            ->color('success')
                                                                               
                                                                               
                                                                              
                                                                         
                                                                           
                                                                         
            ->requiresConfirmation()
            ->modalHeading('Post video tes ke Buffer?')
            ->modalDescription('Akan dikirim ke semua channel yang dipilih untuk akun ini.')
            ->action(function () {
                                                 
                $record = $this->getRecord();

                                                                               
                                                                               
                                                                           
                if (filled($record->test_product_kind)) {
                    $label = OtherProductContentBuilder::label($record->test_product_kind);
                    Notification::make()
                        ->warning()
                        ->title('Video ini untuk produk lain')
                        ->body("Pakai tombol \"Post {$label} ke Buffer\".")
                        ->send();

                    return;
                }

                $this->sendReadyVideoToBuffer(allowMirror: true);
            });
    }

       
                                                                             
                                                                                
                                                                
       
    protected function generateOtherProductAction(string $kind, string $toggleColumn): Action
    {
        $label = OtherProductContentBuilder::label($kind);
        $isImageOnly = $kind === BufferAccount::PRODUCT_MASTER_CPNS;

        return Action::make('generate_'.$kind)
            ->label($isImageOnly ? "Tes — Pilih Gambar {$label}" : "Tes — Generate {$label}")
            ->icon($isImageOnly ? 'heroicon-o-photo' : 'heroicon-o-film')
            ->color('primary')
            ->visible(fn () => ! $this->getRecord()->promote_loker_gianyar && (bool) $this->getRecord()->{$toggleColumn})
            ->disabled(fn () => $this->isGeneratingActively($this->getRecord()))
            ->requiresConfirmation()
            ->modalHeading($isImageOnly ? "Pilih gambar acak {$label}?" : "Generate video {$label}?")
            ->modalDescription($isImageOnly
                ? 'Satu gambar acak dari JSON akan disiapkan tanpa perubahan atau overlay teks.'
                : 'Video di-generate di background queue (~30 detik). Klik "Refresh Status" setelah beberapa saat.')
                                                                                  
                                                                                 
                                                          
            ->schema($kind === BufferAccount::PRODUCT_LELANG ? [
                Select::make('auction_id')
                    ->label('Lot lelang')
                    ->placeholder('Otomatis — lot berikutnya menurut rotasi')
                    ->options(fn () => $this->lelangLotOptions())
                    ->searchable()
                    ->helperText('Kosongkan untuk memakai pilihan otomatis. Lot yang posting sosialnya dinonaktifkan tidak dapat dipilih.'),
            ] : [])
            ->action(function (array $data) use ($kind, $label, $isImageOnly) {
                                                 
                $record = $this->getRecord();

                if ($isImageOnly) {
                    $imageUrl = app(OtherProductMediaResolver::class)
                        ->masterCpnsImage($record->master_cpns_json);
                    if (! $imageUrl) {
                        Notification::make()
                            ->danger()
                            ->title('JSON Master CPNS tidak valid')
                            ->body('Tidak ditemukan URL gambar HTTP(S) yang bisa dipakai.')
                            ->send();

                        return;
                    }

                    $record->fill([
                        'test_status' => BufferAccount::TEST_STATUS_READY,
                        'test_property_id' => null,
                        'test_product_kind' => $kind,
                        'test_video_s3_key' => null,
                        'test_image_url' => $imageUrl,
                        'test_caption' => OtherProductContentBuilder::caption($kind),
                        'test_error' => null,
                        'test_started_at' => now(),
                    ])->save();

                    Notification::make()
                        ->success()
                        ->title('Gambar acak sudah dipilih')
                        ->body("Produk: {$label}. Gambar dan caption siap diperiksa.")
                        ->send();

                    return;
                }

                if (! $isImageOnly && $this->bailIfSyncQueue()) {
                    return;
                }

                $record->fill([
                    'test_status' => BufferAccount::TEST_STATUS_GENERATING,
                    'test_property_id' => null,
                    'test_product_kind' => $kind,
                    'test_video_s3_key' => null,
                    'test_image_url' => null,
                    'test_caption' => null,
                    'test_error' => null,
                    'test_started_at' => now(),
                ])->save();

                $chosenAuctionId = $kind === BufferAccount::PRODUCT_LELANG
                    ? (filled($data['auction_id'] ?? null) ? (int) $data['auction_id'] : null)
                    : null;

                GenerateBufferTestVideo::dispatch($record->id, $kind, $chosenAuctionId);

                Notification::make()
                    ->success()
                    ->title($isImageOnly ? 'Gambar acak sudah dipilih' : 'Video di-generate di background')
                    ->body($isImageOnly
                        ? "Produk: {$label}. Gambar dan caption siap diperiksa."
                        : "Produk: {$label}. Refresh halaman atau klik 'Refresh Status' setelah ~30 detik.")
                    ->send();
            });
    }

       
                                                                               
                                                                          
       
    protected function postOtherProductAction(string $kind, string $toggleColumn): Action
    {
        $label = OtherProductContentBuilder::label($kind);
        $isImageOnly = $kind === BufferAccount::PRODUCT_MASTER_CPNS;

        return Action::make('post_'.$kind)
            ->label("Post {$label} ke Buffer")
            ->icon('heroicon-o-paper-airplane')
            ->color('success')
            ->visible(fn () => ! $this->getRecord()->promote_loker_gianyar && (bool) $this->getRecord()->{$toggleColumn})
            ->requiresConfirmation()
            ->modalHeading('Post '.($isImageOnly ? 'gambar' : 'video')." {$label} ke Buffer?")
            ->modalDescription($kind === BufferAccount::PRODUCT_LELANG
                ? 'Pengiriman pertama memakai channel terpilih. Coba lagi hanya untuk channel yang ditolak Buffer; hasil yang belum pasti harus diperiksa di Buffer.'
                : 'Akan dikirim ke semua channel yang dipilih untuk akun ini.')
            ->action(function () use ($kind, $label, $isImageOnly) {
                                                 
                $record = $this->getRecord();

                if ($record->test_product_kind !== $kind) {
                    Notification::make()
                        ->danger()
                        ->title('Media belum siap')
                        ->body($isImageOnly
                            ? "Klik \"Tes — Pilih Gambar {$label}\" dulu."
                            : "Klik \"Tes — Generate {$label}\" dulu dan tunggu status \"ready\".")
                        ->send();

                    return;
                }

                                                                              
                                                                              
                $this->sendReadyVideoToBuffer(allowMirror: false);
            });
    }

       
                                                          
      
                                                                                  
                                                                                    
                                                                              
      
                                 
       
    protected function lelangLotOptions(): array
    {
        $eligibleIds = app(AuctionSelector::class)->eligibleQuery()->pluck('id')->all();

        return Auction::query()
            ->where('status', Auction::STATUS_ACTIVE)
            ->where('social_posting_enabled', true)
            ->orderByRaw('CASE WHEN id IN ('.(empty($eligibleIds) ? '0' : implode(',', $eligibleIds)).') THEN 0 ELSE 1 END')
            ->orderBy('batas_akhir_penawaran')
            ->limit(200)
            ->get()
            ->mapWithKeys(function (Auction $auction) use ($eligibleIds) {
                $deadline = $auction->batas_akhir_penawaran
                    ? $auction->batas_akhir_penawaran->timezone('Asia/Makassar')->format('d M Y')
                    : 'tanpa batas';
                $mark = in_array($auction->id, $eligibleIds, true) ? '' : ' — di luar rotasi';

                return [$auction->id => "#{$auction->id} · {$auction->title} · tutup {$deadline}{$mark}"];
            })
            ->all();
    }

       
                                                                              
                                                                            
                           
       
    protected function bailIfSyncQueue(): bool
    {
        if (config('queue.default') !== 'sync') {
            return false;
        }
        Notification::make()
            ->danger()
            ->title('Queue connection adalah "sync"')
            ->body('FFmpeg tidak bisa jalan di HTTP request. Set QUEUE_CONNECTION ke "database" atau "redis" di production env, lalu pastikan ada queue worker aktif.')
            ->persistent()
            ->send();

        return true;
    }

       
                                                                               
                                                                             
                                                                        
                                                                              
                             
       
    protected function sendReadyVideoToBuffer(bool $allowMirror): void
    {
                                         
        $record = $this->getRecord();
        if ($record->fresh()->promote_loker_gianyar) {
            Notification::make()->warning()->title('Akun ini hanya untuk Loker Gianyar melalui jadwal otomatis')->send();

            return;
        }

                                                                            
                                                                              
                                                                   
        Log::info('postTestToBuffer: action fired', [
            'buffer_account_id' => $record->id,
            'test_status' => $record->test_status,
            'test_product_kind' => $record->test_product_kind,
            'test_video_s3_key' => $record->test_video_s3_key,
            'channel_ids' => $record->getSelectedChannelIds(),
        ]);

        $isImageOnly = $record->test_product_kind === BufferAccount::PRODUCT_MASTER_CPNS;
        $isAuction = $record->test_product_kind === BufferAccount::PRODUCT_LELANG;

        if ($isAuction) {
            $auction = $record->test_auction_id
                ? Auction::find($record->test_auction_id)
                : null;

            if (! $auction || ! $auction->canBePostedToSocialMedia()) {
                $record->fill([
                    'test_status' => BufferAccount::TEST_STATUS_FAILED,
                    'test_error' => $auction
                        ? $auction->socialPostingBlockReason()
                        : 'Lot lelang untuk video tes ini tidak ditemukan.',
                ])->save();

                Notification::make()
                    ->danger()
                    ->title('Lot tidak boleh diposting')
                    ->body($record->test_error)
                    ->send();

                return;
            }
        }

        $mediaReady = $isImageOnly ? filled($record->test_image_url) : filled($record->test_video_s3_key);
        if ($record->test_status !== BufferAccount::TEST_STATUS_READY || ! $mediaReady) {
            Notification::make()
                ->danger()
                ->title($isImageOnly ? 'Gambar belum siap' : 'Video belum siap')
                ->body($isImageOnly
                    ? 'Pilih gambar dulu.'
                    : 'Generate video dulu dan tunggu sampai status "ready".')
                ->send();

            return;
        }

        $channelIds = $record->getSelectedChannelIds();
        if (empty($channelIds)) {
            Notification::make()
                ->danger()
                ->title('Belum ada channel dipilih')
                ->body('Pilih minimal satu channel di section "Channel Buffer".')
                ->send();

            return;
        }

                                                                          
                                                                               
                                                                    
                                                                               
                                      
        $mediaUrl = $isImageOnly
            ? $record->test_image_url
            : BufferVideoReference::publicUrl($record->test_video_s3_key);
        Log::info('postTestToBuffer: built media URL', [
            'buffer_account_id' => $record->id,
            'media_url' => $mediaUrl,
            'media_type' => $isImageOnly ? 'image' : 'video',
        ]);

        $buffer = app(BufferService::class);
        $caption = $record->test_caption ?? 'Test post';

                                                                  
                                                                           
                                                        
        $serviceByChannel = $buffer->resolveChannelServices($record);
                                                                           
                                                                            
        $locationTag = ($allowMirror && $record->testProperty)
            ? BufferCaptionBuilder::kabupatenLabel($record->testProperty)
            : null;

                                                                       
                                                                       
                                                                        
        $posts = array_map(
            fn ($channelId) => array_filter([
                'channelId' => $channelId,
                'text' => $caption,
                'videoUrl' => $isImageOnly ? null : $mediaUrl,
                'imageUrl' => $isImageOnly ? $mediaUrl : null,
                'now' => true,
                'channelService' => $serviceByChannel[$channelId] ?? null,
                'locationTag' => $locationTag,
            ], fn ($value) => $value !== null),
            $channelIds,
        );
        try {
            $results = $isAuction
                ? app(AuctionTestPosting::class)->send($record, $posts)
                : $buffer->createPostBatch($record, $posts);
        } catch (\Throwable $e) {
            Log::error('postTestToBuffer: createPostBatch failed', [
                'buffer_account_id' => $record->id,
                'media_url' => $mediaUrl,
                'error' => $isAuction ? $e::class : $e->getMessage(),
            ]);
            Notification::make()
                ->danger()
                ->title('Post ke Buffer gagal')
                ->body($isAuction && ! ($e instanceof \DomainException || $e instanceof \App\Exceptions\AuctionPostingNotApproved)
                    ? 'Periksa status tes dan riwayat Buffer sebelum mencoba lagi.'
                    : $e->getMessage())
                ->persistent()
                ->send();

            return;
        }

        $successes = [];
        $failures = [];
        $unconfirmed = [];
        foreach ($results as $r) {
            if ($r['postId'] !== null) {
                $successes[] = "{$r['channelId']} → {$r['postId']}";
            } else {
                if (in_array($r['submissionState'] ?? null, ['submitting', 'unknown'], true)) {
                    $unconfirmed[] = $r['channelId'];
                }
                Log::warning('postTestToBuffer: createPost failed', [
                    'buffer_account_id' => $record->id,
                    'channel_id' => $r['channelId'],
                    'media_url' => $mediaUrl,
                    'error' => $r['error'],
                ]);
                $failures[] = "{$r['channelId']}: ".$r['error'];
            }
        }

        Log::info('postTestToBuffer: action complete', [
            'buffer_account_id' => $record->id,
            'successes' => count($successes),
            'failures' => count($failures),
        ]);

                                                                              
                                                                              
                                                        
        if ($allowMirror && ! $isAuction && ! empty($successes) && $record->testProperty) {
            app(SocialMediaPostMirror::class)->mirror(
                $record->testProperty,
                $record,
                $results,
                $serviceByChannel,
            );
        }

        if ($unconfirmed !== []) {
            Notification::make()->warning()
                ->title('Hasil posting belum pasti')
                ->body('Periksa channel berikut di Buffer; channel ini tidak akan dikirim ulang: '.implode(', ', $unconfirmed).".\n".implode("\n", $failures))
                ->persistent()
                ->send();
        } elseif (! empty($successes) && empty($failures)) {
            Notification::make()
                ->success()
                ->title('Posted ke Buffer')
                ->body(implode("\n", $successes))
                ->send();
            if (! $isAuction) {
                $record->clearTestState();
            }
        } elseif (! empty($successes)) {
            Notification::make()
                ->warning()
                ->title('Sebagian channel berhasil')
                ->body("OK:\n".implode("\n", $successes)."\n\nGagal:\n".implode("\n", $failures))
                ->send();
        } else {
            Notification::make()
                ->danger()
                ->title('Post ke Buffer gagal')
                ->body(implode("\n", $failures))
                ->send();
        }
    }

       
                                                                            
                                                                           
                                                                        
                                                                     
                                   
       
    protected function isGeneratingActively(BufferAccount $record): bool
    {
        if ($record->test_status !== BufferAccount::TEST_STATUS_GENERATING) {
            return false;
        }
        if (! $record->test_started_at) {
            return false;                                             
        }

        return $record->test_started_at->gt(now()->subMinutes(10));
    }
}
