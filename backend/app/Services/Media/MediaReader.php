<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Exceptions\MediaReaderException;

/**
 * Reads what the gallery keeps about a media file out of the file itself. That
 * takes ffmpeg and GD, and a file can be made to take over the program that
 * opens it, so nothing else in the app opens one with them.
 */
interface MediaReader
{
    /**
     * Read from the file at $path, an 'image' or a 'video' (Media::typeOf()),
     * what $wanted names. What the file doesn't give is left empty.
     *
     * @throws MediaReaderException
     */
    public function read(string $path, string $mediaType, MediaDerivative ...$wanted): MediaReading;
}
