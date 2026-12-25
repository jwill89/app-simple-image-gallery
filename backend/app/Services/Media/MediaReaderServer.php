<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Exceptions\MediaReaderException;

/**
 * The media reader's end of a connection from the app (SocketMediaReader has
 * the other). Each carries one file:
 *
 * 1. The reader greets, which tells the app it has room for the file.
 * 2. The app sends a line of JSON saying what the file is and what to read
 *    from it, then the file.
 * 3. The reader answers with a line of JSON, in which each thumbnail is its
 *    length, then the thumbnails.
 */
final readonly class MediaReaderServer
{
    public const string GREETING = "ready\n";

    /** The longest line either side sends, in bytes. */
    public const int LONGEST_LINE = 4096;

    private const int LONGEST_PROBLEM = 300;

    public function __construct(private MediaReader $reader) {}

    /**
     * Read the file sent on $in and answer on $out.
     *
     * @param resource $in
     * @param resource $out
     */
    public function serve($in, $out): void
    {
        fwrite($out, self::GREETING);

        $request = json_decode((string) fgets($in, self::LONGEST_LINE), true);
        $type = $request['type'] ?? null;
        $extension = $request['extension'] ?? null;
        $size = $request['size'] ?? null;
        $wanted = $request['wanted'] ?? null;
        if (!is_string($type) || !is_string($extension) || preg_match('/^[a-z0-9]{1,8}$/D', $extension) !== 1 || !is_int($size) || !is_array($wanted)) {
            throw new MediaReaderException('What to read wasn\'t said.');
        }

        // ffmpeg goes by the extension as well as the content.
        $path = sys_get_temp_dir() . '/gallery-media-' . bin2hex(random_bytes(8)) . ".{$extension}";
        try {
            $this->store($in, $path, $size);
            $reading = $this->reader->read($path, $type, ...array_map(MediaDerivative::from(...), array_filter($wanted, is_string(...))));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }

        fwrite($out, json_encode([
            'fingerprint' => $reading->fingerprint,
            'problem' => substr($reading->problem, 0, self::LONGEST_PROBLEM),
            ...$reading->metadata,
            'thumbnails' => array_map(strlen(...), $reading->thumbnails),
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) . "\n" . implode('', $reading->thumbnails));
    }

    /** @param resource $in */
    private function store($in, string $path, int $size): void
    {
        $file = fopen($path, 'xb');
        if ($file === false) {
            throw new MediaReaderException('There is nowhere to put the file.');
        }

        try {
            if (stream_copy_to_stream($in, $file, $size) !== $size) {
                throw new MediaReaderException('The file didn\'t arrive whole.');
            }
        } finally {
            fclose($file);
        }
    }
}
