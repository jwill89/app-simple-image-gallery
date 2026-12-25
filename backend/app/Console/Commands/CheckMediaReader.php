<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\MediaReaderException;
use App\Services\Media\MediaDerivative;
use App\Services\Media\MediaReader;
use App\Services\Media\SocketMediaReader;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Has the media reader read a small animated GIF, which takes each of its
 * tools: GD for the fingerprint, ffprobe for the duration and ffmpeg for the
 * thumbnails. The deploy runs it, and puts the previous release back if it
 * fails.
 */
#[Description('Check that the media reader service answers and has its tools (changes nothing)')]
#[Signature('gallery:check-reader')]
final class CheckMediaReader extends Command
{
    /** 16 by 16 pixels, two frames of half a second. */
    private const string SAMPLE = 'R0lGODlhEAAQAIAAABQePObcyCH5BAAyAAAALAAAAAAQABAAAAIahI+py+0dooxszmrpylrxgGWhNV7PiaaqUgAAIfkEADIAAAAsAAAAABAAEAAAAhmEj6nL7a+CnJJRam9deseeaeE1YtCJpk0BADs=';

    public function handle(MediaReader $reader): int
    {
        if (!$reader instanceof SocketMediaReader) {
            $this->error('There is no media reader service here: the app opens media files itself unless APP_ENV is production.');

            return self::FAILURE;
        }

        $sample = sys_get_temp_dir() . '/gallery-check-' . bin2hex(random_bytes(8)) . '.gif';
        try {
            file_put_contents($sample, base64_decode(self::SAMPLE, true));
            $reading = $reader->read($sample, 'video', ...MediaDerivative::cases());
        } catch (MediaReaderException $e) {
            $this->error("{$e->getMessage()} See journalctl -u gallery-media.socket -t gallery-media.");

            return self::FAILURE;
        } finally {
            @unlink($sample);
        }

        $failed = array_keys(array_filter([
            'GD (no fingerprint)' => $reading->fingerprint === null,
            'ffprobe (no duration)' => $reading->metadata['duration'] <= 0.0,
            'ffmpeg (no thumbnails)' => $reading->thumbnails === [] || in_array('', $reading->thumbnails, true),
        ]));
        if ($failed !== []) {
            $this->error('The media reader answers, but not all of its tools work: ' . implode(', ', $failed) . '.');

            return self::FAILURE;
        }
        $this->info('The media reader answers, and GD, ffprobe and ffmpeg work in it.');

        return self::SUCCESS;
    }
}
