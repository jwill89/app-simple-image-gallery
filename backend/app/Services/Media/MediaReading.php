<?php

declare(strict_types=1);

namespace App\Services\Media;

/** What a MediaReader read from a file. */
final readonly class MediaReading
{
    /**
     * @param ?string $fingerprint Null when it wasn't asked for, or couldn't be computed.
     * @param string $problem Why the fingerprint couldn't be computed.
     * @param array{width: int, height: int, duration: float} $metadata Each 0 where the file doesn't say.
     * @param list<string> $thumbnails The WebP files' contents, in the order of
     *                                 Media::thumbnailPaths(), '' for one that couldn't be made.
     */
    public function __construct(
        public ?string $fingerprint = null,
        public string $problem = '',
        public array $metadata = ['width' => 0, 'height' => 0, 'duration' => 0.0],
        public array $thumbnails = [],
    ) {}
}
