<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

   
                                                               
  
                                                                       
                                                                        
                                                                         
                                                               
  
                                                                    
                                       
   
class LelangPhotoMirror
{
    public function isEnabled(): bool
    {
        if (! (bool) config('lelang.mirror_photos_to_s3', false)) {
            return false;
        }
        $disk = (string) config('lelang.mirror_s3_disk', 's3');

        return $this->diskConfigured($disk);
    }

       
                                                                          
                                                                     
       
    public function mirror(string $absoluteUpstreamUrl): ?string
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $key = $this->keyForUrl($absoluteUpstreamUrl);
        if ($key === null) {
            return null;
        }

        $disk = $this->disk();
        if ($disk === null) {
            return null;
        }

        try {
            if ($disk->exists($key)) {
                return $disk->url($key);
            }
        } catch (\Throwable $e) {
                                                                          
                                                                 
        }

        try {
            $response = Http::timeout(5)
                ->retry(0, 1000, throw: false)
                ->withHeaders([
                    'User-Agent' => (string) config('lelang.user_agent', 'Mozilla/5.0'),
                    'Referer' => (string) config('lelang.referer', 'https://lelang.go.id/'),
                ])
                ->get($absoluteUpstreamUrl);

            if ($response->failed()) {
                Log::warning('LelangPhotoMirror: upstream HTTP failure', [
                    'url' => $absoluteUpstreamUrl,
                    'status' => $response->status(),
                ]);

                return null;
            }

            $body = $response->body();
            if ($body === '') {
                return null;
            }

            $contentType = $response->header('Content-Type') ?: 'application/octet-stream';

            $disk->put($key, $body, [
                'visibility' => 'public',
                'ContentType' => $contentType,
            ]);

            return $disk->url($key);
        } catch (\Throwable $e) {
            Log::warning('LelangPhotoMirror: mirror failed', [
                'url' => $absoluteUpstreamUrl,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

       
                                                              
      
                                                                         
                                                                                
                                                                                 
       
    public function mirrorBytes(string $absoluteUpstreamUrl, string $bytes, ?string $contentType = null): ?string
    {
        if (! $this->isEnabled() || $bytes === '') {
            return null;
        }

        $key = $this->keyForUrl($absoluteUpstreamUrl);
        $disk = $this->disk();

        if ($key === null || $disk === null) {
            return null;
        }

        try {
            if (! $disk->exists($key)) {
                $disk->put($key, $bytes, [
                    'visibility' => 'public',
                    'ContentType' => $contentType ?: 'application/octet-stream',
                ]);
            }

            return $disk->url($key);
        } catch (\Throwable $e) {
            Log::warning('LelangPhotoMirror: supplied-byte mirror failed', [
                'url' => $absoluteUpstreamUrl,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

       
                                                          
      
                                                                           
                                                                              
                                                                                  
       
    public function keyForUrl(string $absoluteUrl): ?string
    {
        $parts = parse_url($absoluteUrl);
        if (! is_array($parts) || ! isset($parts['path'])) {
            return null;
        }

                                                                            
        $path = $parts['path'];
        foreach (['/lelang/', '/uploads/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $path = substr($path, strlen($prefix));
                break;
            }
        }

        $prefix = trim((string) config('lelang.mirror_s3_prefix', 'auction-photos'), '/');

        return $prefix.'/'.ltrim($path, '/');
    }

       
                                                                               
      
                                                                                   
                                                                                   
                                                                                 
                                                                                   
                                                                                 
                           
      
                                                                                     
                                                     
      
                                            
                                            
                                 
       
    public function preferMirrored(array $incoming, array $existing): array
    {
        $mirroredByKey = [];

        foreach ($existing as $url) {
            if (! is_string($url) || $this->isUpstreamUrl($url)) {
                continue;
            }

            $path = ltrim((string) (parse_url($url, PHP_URL_PATH) ?? ''), '/');

            if ($path !== '') {
                $mirroredByKey[$path] = $url;
            }
        }

        if ($mirroredByKey === []) {
            return $incoming;
        }

        return array_map(function ($url) use ($mirroredByKey) {
            if (! is_string($url) || ! $this->isUpstreamUrl($url)) {
                return $url;
            }

            $key = $this->keyForUrl($url);

            return $key !== null && isset($mirroredByKey[$key]) ? $mirroredByKey[$key] : $url;
        }, $incoming);
    }

       
                                                                        
      
                                                                             
                                                                            
                                                                     
      
                                        
                                                                                
       
    public function mirrorAll(array $urls): array
    {
        $photos = [];
        $unmirrored = [];

        foreach ($urls as $url) {
            if (! is_string($url) || trim($url) === '') {
                continue;
            }

            $url = trim($url);

            if (! $this->isUpstreamUrl($url)) {
                $photos[] = $url;

                continue;
            }

            $mirrored = $this->mirror($url);

            if (is_string($mirrored) && $mirrored !== '') {
                $photos[] = $mirrored;
            } else {
                $unmirrored[] = $url;
            }
        }

        return [
            'photos' => array_values(array_unique($photos)),
            'unmirrored' => array_values(array_unique($unmirrored)),
        ];
    }

                                                                                     
    public function isUpstreamUrl(string $url): bool
    {
        return str_contains(mb_strtolower((string) (parse_url($url, PHP_URL_HOST) ?? '')), 'lelang.go.id');
    }

    protected function disk(): ?Filesystem
    {
        try {
            return Storage::disk((string) config('lelang.mirror_s3_disk', 's3'));
        } catch (\Throwable $e) {
            Log::warning('LelangPhotoMirror: storage disk unavailable', ['error' => $e->getMessage()]);

            return null;
        }
    }

    protected function diskConfigured(string $diskName): bool
    {
        $key = sprintf('filesystems.disks.%s.bucket', $diskName);
        $bucket = config($key);

        return is_string($bucket) && $bucket !== '';
    }
}
