<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Services\Fingerprinter;
use Override;
use Throwable;

/**
 * Reads a media file in the process that asks: the media reader's own process
 * in production (MediaReaderServer), and the app itself in development and the
 * tests, which have no such service.
 */
final readonly class LocalMediaReader implements MediaReader
{
    public function __construct(
        private Fingerprinter $fingerprinter,
        private MediaMetadata $metadata,
        private Thumbnailer $thumbnailer,
    ) {}

    #[Override]
    public function read(string $path, string $mediaType, MediaDerivative ...$wanted): MediaReading
    {
        $fingerprint = null;
        $problem = '';
        if (in_array(MediaDerivative::Fingerprints, $wanted, true)) {
            try {
                $fingerprint = $this->fingerprinter->fingerprint($path);
            } catch (Throwable $e) {
                $problem = $e->getMessage();
            }
        }

        return new MediaReading(
            $fingerprint,
            $problem,
            in_array(MediaDerivative::Metadata, $wanted, true) ? $this->metadata->read($path, $mediaType) : new MediaReading()->metadata,
            in_array(MediaDerivative::Thumbnails, $wanted, true) ? $this->thumbnailer->make($path, $mediaType) : [],
        );
    }
}
