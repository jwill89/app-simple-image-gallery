<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Exceptions\MediaReaderException;
use Override;

/**
 * Has a media file read by the media reader, a service with an account of its
 * own that sees neither the app's settings nor its data and has no network, so
 * a file made to take over ffmpeg or GD finds nothing there to take. The file
 * is sent over the service's socket (MediaReaderServer has the other end), and
 * what comes back is checked, since such a file could have written it.
 */
final readonly class SocketMediaReader implements MediaReader
{
    /** Seconds to wait for an answer: a little over what the service's unit gives one file. */
    private const int TIME_LIMIT = 340;

    private const int LARGEST_THUMBNAIL = 1024 * 1024;

    /**
     * @param string $address The service's socket, such as unix:///run/example.sock.
     * @param float $patience Seconds to keep asking while the service is busy with
     *                        other files, or not up.
     */
    public function __construct(private string $address, private float $patience = 30.0) {}

    #[Override]
    public function read(string $path, string $mediaType, MediaDerivative ...$wanted): MediaReading
    {
        $file = @fopen($path, 'rb');
        if ($file === false) {
            throw new MediaReaderException('The file can\'t be opened to send to the media reader.');
        }

        $service = null;
        try {
            $service = $this->connect();
            $size = fstat($file)['size'] ?? 0;
            $request = json_encode([
                'type' => $mediaType,
                'extension' => strtolower(pathinfo($path, PATHINFO_EXTENSION)),
                'size' => $size,
                'wanted' => array_values($wanted),
            ], JSON_THROW_ON_ERROR);
            if (@fwrite($service, "{$request}\n") === false || @stream_copy_to_stream($file, $service, $size) !== $size) {
                throw new MediaReaderException('The media reader stopped before it had the whole file.');
            }

            return $this->answer($service);
        } finally {
            fclose($file);
            if ($service !== null) {
                fclose($service);
            }
        }
    }

    /**
     * A connection the service has greeted. It closes one it has no room for
     * without a word.
     *
     * @return resource
     */
    private function connect()
    {
        $deadline = microtime(true) + $this->patience;
        while (true) {
            $service = @stream_socket_client($this->address, timeout: 5);
            if ($service !== false) {
                stream_set_timeout($service, max(5, (int) ceil($deadline - microtime(true))));
                if (@fgets($service, MediaReaderServer::LONGEST_LINE) === MediaReaderServer::GREETING) {
                    stream_set_timeout($service, self::TIME_LIMIT);

                    return $service;
                }
                fclose($service);
            }
            if (microtime(true) >= $deadline) {
                throw new MediaReaderException('The media reader isn\'t answering.');
            }
            usleep(500_000);
        }
    }

    /** @param resource $service */
    private function answer($service): MediaReading
    {
        $answer = json_decode((string) @fgets($service, MediaReaderServer::LONGEST_LINE), true);
        if (!is_array($answer)) {
            throw new MediaReaderException('The media reader stopped before it answered.');
        }

        $fingerprint = $answer['fingerprint'] ?? null;
        if ($fingerprint !== null && (!is_string($fingerprint) || preg_match('/^[01]{64}$/D', $fingerprint) !== 1)) {
            throw new MediaReaderException('The media reader\'s fingerprint isn\'t one.');
        }

        $lengths = $answer['thumbnails'] ?? null;
        if (!is_array($lengths) || !array_is_list($lengths) || !in_array(count($lengths), [0, count(Thumbnailer::SIZES)], true)) {
            throw new MediaReaderException('The media reader\'s answer isn\'t whole.');
        }

        $problem = $answer['problem'] ?? null;

        return new MediaReading(
            $fingerprint,
            is_string($problem) ? (string) preg_replace('/[^\x20-\x7E]+/', ' ', $problem) : '',
            [
                'width' => (int) $this->number($answer['width'] ?? null),
                'height' => (int) $this->number($answer['height'] ?? null),
                'duration' => $this->number($answer['duration'] ?? null),
            ],
            array_map(fn(mixed $length, int $size): string => $this->thumbnail($service, $length, $size), $lengths, $lengths === [] ? [] : Thumbnailer::SIZES),
        );
    }

    /** A size or a duration, 0 (not known) for one no media file has, which a corrupt file can claim. */
    private function number(mixed $value): float
    {
        if (!is_int($value) && !is_float($value)) {
            throw new MediaReaderException('The media reader\'s answer is missing a number.');
        }

        return $value >= 0 && $value <= 1e9 ? (float) $value : 0.0;
    }

    /**
     * The next thumbnail the service sends, $length bytes: a WebP of at most
     * $size pixels a side, or '' where it made none.
     *
     * @param resource $service
     */
    private function thumbnail($service, mixed $length, int $size): string
    {
        if ($length === 0) {
            return '';
        }

        $thumbnail = is_int($length) && $length > 0 && $length <= self::LARGEST_THUMBNAIL ? (string) stream_get_contents($service, $length) : '';
        $image = $thumbnail !== '' && strlen($thumbnail) === $length ? @getimagesizefromstring($thumbnail) : false;
        if ($image === false || $image[2] !== IMAGETYPE_WEBP || max($image[0], $image[1]) > $size) {
            throw new MediaReaderException('The media reader\'s thumbnail isn\'t one.');
        }

        return $thumbnail;
    }
}
