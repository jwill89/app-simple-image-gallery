<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Media;
use App\Support\Timestamp;
use RuntimeException;

/**
 * Adds a file to the gallery: its media row, with the type, the perceptual
 * fingerprint (images only; duplicate detection compares them) and the
 * metadata read from the file, and its thumbnails.
 */
final readonly class MediaIngest
{
    public function __construct(private MediaReader $reader) {}

    /**
     * The file at $path, as the media item $fileName with this MD5. Its
     * file_time (a Unix time or a stored timestamp) orders the listings: an
     * upload's is when it was uploaded, a nightly ingest's when the file was
     * last modified.
     *
     * @param bool $thumbnails Make the thumbnails now; an upload queues them
     *                         instead (RebuildFromFile), as ffmpeg can be slow.
     */
    public function add(string $path, string $fileName, string $hash, int|string $fileTime, bool $thumbnails = true): Media
    {
        $type = Media::typeOf($path);
        $reading = $this->reader->read($path, $type, MediaDerivative::Metadata, ...array_filter([
            $type === 'image' ? MediaDerivative::Fingerprints : null,
            $thumbnails ? MediaDerivative::Thumbnails : null,
        ]));
        if ($type === 'image' && $reading->fingerprint === null) {
            throw new RuntimeException($reading->problem);
        }

        $media = Media::query()->create([
            'media_type' => $type,
            'file_name' => $fileName,
            'file_time' => is_int($fileTime) ? Timestamp::of($fileTime) : $fileTime,
            'hash' => $hash,
            'bits_fingerprint' => (string) $reading->fingerprint,
            ...$reading->metadata,
            'file_size' => (int) @filesize($path),
        ]);
        $media->saveThumbnails($reading->thumbnails);

        return $media;
    }
}
