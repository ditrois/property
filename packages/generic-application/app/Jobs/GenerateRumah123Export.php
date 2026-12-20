<?php

namespace App\Jobs;

use App\Models\Property;
use App\Services\GitHubIssueCreator;
use App\Services\RecurringIssues\Rumah123UploadOutbox;
use App\Services\Rumah123ExportBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

   
                                                                     
                                                                   
  
             
                                                                                    
                                                                              
   
class GenerateRumah123Export implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(
        public ?int $propertyId = null,
        public ?int $requestedByUserId = null,
    ) {}

    public function handle(Rumah123ExportBuilder $builder, GitHubIssueCreator $github): void
    {
        $properties = $this->loadProperties();

        if ($properties->isEmpty()) {
            Log::info('GenerateRumah123Export: nothing to export', [
                'mode' => $this->propertyId ? "single:{$this->propertyId}" : 'bulk',
            ]);

            return;
        }

        app(Rumah123UploadOutbox::class)->run($properties, fn ($selected) => $this->prepareExport($selected, $builder), $github);
    }

    protected function prepareExport(Collection $properties, Rumah123ExportBuilder $builder): ?array
    {
        $localBase = storage_path('app/rumah123-export-'.Str::uuid()->toString());
        mkdir($localBase, 0775, true);

        try {
            try {
                $zips = $builder->build($properties, $localBase, persistResolvedArea: false);
            } catch (ValidationException $exception) {
                                                                             
                                                                           
                Log::warning('GenerateRumah123Export: blocked by incomplete source data', [
                    'property_ids' => $properties->pluck('id')->all(),
                    'errors' => $exception->errors(),
                ]);

                return null;
            }

            $uploaded = $this->uploadZips($zips);

            $expiresAt = now()->addDays(7);
            $files = array_map(fn ($z) => [
                'filename' => basename($z['s3_path']),
                'url' => media_disk('private')->temporaryUrl($z['s3_path'], $expiresAt),
                'bytes' => $z['bytes'],
                'properties' => $z['properties'],
            ], $uploaded);

            return ['title' => $this->issueTitle($properties), 'body' => $this->issueBody($properties, $files, $expiresAt),
                'expires_at' => $expiresAt->utc()->toIso8601String()];
        } finally {
            $this->cleanup($localBase);
        }
    }

       
                                       
       
    protected function loadProperties()
    {
                                                                         
                                                                            
                                                                        
                                          
        $query = Property::query()
            ->where('status', 'Published')
            ->whereNull('posted_on_rumah123_at')
            ->with(['category', 'location.rumah123Area'])
            ->orderBy('id');

        if ($this->propertyId !== null) {
            return $query->whereKey($this->propertyId)->get();
        }

        return $query->get();
    }

       
                                                                    
      
                                                                               
                                                                           
       
    protected function uploadZips(array $zips): array
    {
        $disk = media_disk('private');
        $datePrefix = 'exports/rumah123/'.now()->format('Y/m/d').'/'.Str::uuid()->toString();

        $out = [];
        foreach ($zips as $zip) {
            $remote = $datePrefix.'/'.basename($zip['path']);
            $stream = fopen($zip['path'], 'rb');
            $disk->writeStream($remote, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            $out[] = [
                's3_path' => $remote,
                'bytes' => $zip['bytes'],
                'properties' => $zip['properties'],
            ];
        }

        return $out;
    }

       
                                                    
       
    protected function issueTitle($properties): string
    {
        if ($this->propertyId !== null && $properties->count() === 1) {
            $title = $properties->first()->title ?? "Properti #{$this->propertyId}";

            return "Upload ke Rumah123: {$title}";
        }

        return "Upload {$properties->count()} properti ke Rumah123";
    }

       
                                                    
                                                                                             
       
    protected function issueBody($properties, array $files, \DateTimeInterface $expiresAt): string
    {
        return app(\App\Contracts\Rumah123IssueBody::class)->build($properties, $files, $expiresAt);
    }

    protected function cleanup(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        @rmdir($dir);
    }
}
