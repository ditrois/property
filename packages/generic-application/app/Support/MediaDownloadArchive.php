<?php

namespace App\Support;

use Closure;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;
use WeakReference;
use ZipArchive;

/** Owns only disposable download files, never the original storage objects. */
final class MediaDownloadArchive
{
    private const MAX_BYTES = 1073741824; // 1 GiB, plus space for the ZIP.

    private $lock = null;

    private ?string $directory = null;

    private ?ZipArchive $zip = null;

    public function __construct(private readonly string $root) {}

    /** @param Closure(string): ?array{size: int, stream: resource} $open */
    public function build(array $files, Closure $open): string
    {
        if (is_link($this->root) || (! is_dir($this->root) && ! @mkdir($this->root, 0700, true) && ! is_dir($this->root))) {
            throw new RuntimeException('Cannot prepare private download storage.');
        }
        $this->lock = fopen($this->root.'/build.lock', 'c');
        if (! is_resource($this->lock) || ! flock($this->lock, LOCK_EX | LOCK_NB)) {
            $this->cleanup();
            throw new HttpException(503, 'Unduhan ZIP lain sedang diproses. Coba lagi sebentar.', null, ['Retry-After' => '30']);
        }
        // Also cleans up on disconnect, fatal error, or a response never sent.
        $owner = WeakReference::create($this);
        register_shutdown_function(static function () use ($owner): void {
            $owner->get()?->cleanup();
        });

        try {
            // Holding the exclusive lock proves no live download owns these.
            foreach (glob($this->root.'/archive-*', GLOB_ONLYDIR) ?: [] as $old) {
                if (preg_match('/\Aarchive-[a-f0-9]{24}\z/D', basename($old)) && ! is_link($old)) {
                    $this->removeDirectory($old);
                }
            }
            $this->directory = $this->root.'/archive-'.bin2hex(random_bytes(12));
            if (! mkdir($this->directory, 0700)) {
                throw new RuntimeException('Cannot prepare archive workspace.');
            }
            if (count($files) > 200) {
                throw new HttpException(413, 'Terlalu banyak berkas untuk satu unduhan ZIP.');
            }
            $path = $this->directory.'/media.zip';
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot create media archive.');
            }
            $this->zip = $zip;
            $bytes = 0;
            $added = 0;
            $started = hrtime(true);
            foreach ($files as $name => $key) {
                if ($name !== basename($name) || str_contains($name, '\\')) {
                    throw new RuntimeException('Unsafe archive entry.');
                }
                $source = $open($key);
                if ($source === null) {
                    continue;
                }
                $input = $source['stream'] ?? null;
                $output = null;
                try {
                    $size = $source['size'] ?? null;
                    if (! is_resource($input) || ! is_int($size) || $size < 0) {
                        throw new RuntimeException('Cannot read media stream.');
                    }
                    if ($bytes + $size > self::MAX_BYTES) {
                        throw new HttpException(413, 'Ukuran ZIP maksimal 1 GiB. Unduh kategori lebih kecil.');
                    }
                    // Leave room for all staged files, their ZIP, and headroom.
                    $free = disk_free_space($this->root);
                    if ($free === false || $free < $bytes + 2 * $size + 134217728) {
                        throw new HttpException(503, 'Ruang unduhan sementara tidak mencukupi.');
                    }
                    $local = $this->directory.'/source-'.$added;
                    $output = fopen($local, 'xb');
                    if (! is_resource($output)) {
                        throw new RuntimeException('Cannot stage media file.');
                    }
                    $copied = 0;
                    while (! feof($input)) {
                        if ((hrtime(true) - $started) > 60_000_000_000) {
                            throw new HttpException(503, 'Pembuatan ZIP terlalu lama. Unduh kategori lebih kecil.');
                        }
                        // fread updates EOF consistently on both regular and
                        // remote streams; Linux stream_copy_to_stream fast paths
                        // can return zero without updating the EOF flag.
                        $chunk = fread($input, min(1048576, $size - $copied + 1));
                        if ($chunk === false || ($chunk === '' && ! feof($input))) {
                            throw new RuntimeException('Media stream interrupted.');
                        }
                        $length = strlen($chunk);
                        $offset = 0;
                        while ($offset < $length) {
                            $written = fwrite($output, substr($chunk, $offset));
                            if ($written === false || $written === 0) {
                                throw new RuntimeException('Cannot write staged media.');
                            }
                            $offset += $written;
                        }
                        $copied += $length;
                        if ($copied > $size) {
                            throw new RuntimeException('Media changed during download.');
                        }
                    }
                    if ($copied !== $size || ! fflush($output)) {
                        throw new RuntimeException('Incomplete media download.');
                    }
                    $bytes += $copied;
                } finally {
                    if (is_resource($input)) {
                        fclose($input);
                    }
                    if (is_resource($output)) {
                        fclose($output);
                    }
                }
                if (! $this->zip->addFile($local, $name)
                    || ! $this->zip->setCompressionName($name, ZipArchive::CM_STORE)) {
                    throw new RuntimeException('Cannot add staged media to archive.');
                }
                $added++;
            }
            if ($added === 0) {
                throw new HttpException(404);
            }
            if (! $this->zip->close()) {
                throw new RuntimeException('Cannot finish media archive.');
            }
            $this->zip = null;
            // addFile needs its sources until close; release them before sending.
            foreach (glob($this->directory.'/source-*') ?: [] as $source) {
                unlink($source);
            }
            clearstatcache(true, $path);

            return $path;
        } catch (Throwable $error) {
            $this->cleanup();
            throw $error;
        }
    }

    public function cleanup(): void
    {
        try {
            if ($this->zip !== null) {
                $zip = $this->zip;
                $this->zip = null;
                $zip->unchangeAll();
                $zip->close();
            }
        } finally {
            try {
                if ($this->directory !== null) {
                    $this->removeDirectory($this->directory);
                    $this->directory = null;
                }
            } finally {
                if (is_resource($this->lock)) {
                    flock($this->lock, LOCK_UN);
                    fclose($this->lock);
                }
                $this->lock = null;
            }
        }
    }

    public function __destruct()
    {
        // An abandoned, unsent response should not retain the download lock
        // until request shutdown (also relevant to long-lived CLI callers).
        $this->cleanup();
    }

    private function removeDirectory(string $directory): void
    {
        foreach (glob($directory.'/*') ?: [] as $file) {
            if (is_file($file) || is_link($file)) {
                unlink($file);
            }
        }
        rmdir($directory);
    }
}
