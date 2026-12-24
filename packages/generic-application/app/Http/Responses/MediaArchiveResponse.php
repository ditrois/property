<?php

namespace App\Http\Responses;

use App\Support\MediaDownloadArchive;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class MediaArchiveResponse extends BinaryFileResponse
{
    public function __construct(private readonly MediaDownloadArchive $archive, string $path, string $name)
    {
        parent::__construct($path, 200, [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store',
            // The proxy's FastCGI temp directory may itself be RAM-backed.
            'X-Accel-Buffering' => 'no',
        ], false);
        $this->setContentDisposition('attachment', $name);
    }

    public function sendContent(): static
    {
        try {
            return parent::sendContent();
        } finally {
            $this->archive->cleanup();
        }
    }
}
