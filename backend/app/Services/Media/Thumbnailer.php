<?php

declare(strict_types=1);

namespace App\Services\Media;

use Illuminate\Process\Factory;
use Symfony\Component\Process\Exception\RuntimeException;

/**
 * Makes a media file's WebP thumbnails, fitted within 200px and 400px (the
 * @2x), with ffmpeg. An image's or GIF's comes from its first frame; a video's
 * from a representative frame (ffmpeg's thumbnail filter), or its first frame
 * when that fails on a very short video. The video's frames are scaled before
 * the filter picks one: it holds a batch of 100, which at full size takes over
 * a gigabyte for a 4K video. Without ffmpeg there are none, and the gallery
 * shows its placeholder.
 */
final readonly class Thumbnailer
{
    /** The longest side of each thumbnail, in the order of Media::thumbnailPaths(). */
    public const array SIZES = [200, 400];

    private const int QUALITY = 80;

    /** ffmpeg is stopped after this many seconds. */
    private const int TIME_LIMIT = 60;

    public function __construct(private Factory $processes) {}

    /**
     * The thumbnails of the file at $path, '' for one that couldn't be made.
     *
     * @return list<string>
     */
    public function make(string $path, string $mediaType): array
    {
        $fromVideo = $mediaType === 'video' && strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'gif';

        return array_map(function (int $size) use ($path, $fromVideo): string {
            $scale = "scale='min({$size},iw)':'min({$size},ih)':flags=lanczos:force_original_aspect_ratio=decrease";
            $thumbnail = $fromVideo ? $this->ffmpeg($path, "{$scale},thumbnail") : '';

            return $thumbnail !== '' ? $thumbnail : $this->ffmpeg($path, $scale);
        }, self::SIZES);
    }

    /** The first frame of $filter's output as a WebP, or '' when that failed. */
    private function ffmpeg(string $source, string $filter): string
    {
        $output = sys_get_temp_dir() . '/gallery-thumbnail-' . bin2hex(random_bytes(8)) . '.webp';

        try {
            $result = $this->processes->newPendingProcess()->timeout(self::TIME_LIMIT)
                ->run(['ffmpeg', '-i', $source, '-vf', $filter, '-frames:v', '1', '-c:v', 'libwebp', '-q:v', (string) self::QUALITY, '-y', $output]);

            return $result->successful() && is_file($output) ? (string) file_get_contents($output) : '';
        } catch (RuntimeException) {
            return '';
        } finally {
            if (is_file($output)) {
                unlink($output);
            }
        }
    }
}
