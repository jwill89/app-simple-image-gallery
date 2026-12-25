<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Media;
use App\Services\Media\MediaDerivative;
use App\Services\Media\MediaReader;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Rebuilds a media item's thumbnails, fingerprint or metadata from its file in
 * media/full/. An item whose file is missing is skipped, except for its
 * fingerprint, which is cleared, as is one that can't be computed: a stale
 * fingerprint would be compared with fresh ones, and a cleared one only takes
 * the image out of the duplicate scan. An item deleted before its turn is
 * dropped.
 *
 * ffmpeg can take minutes over a long video's thumbnail, hence the timeout, which
 * leaves the media reader its whole time limit after a wait for it
 * (queue.connections.database.retry_after allows for it). The tries are spread
 * out so that one outlasts a reader that is busy or down for a while.
 */
#[Backoff([60, 600])]
#[DeleteWhenMissingModels]
#[Timeout(420)]
final class RebuildFromFile implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Media $media, public readonly MediaDerivative $derivative) {}

    public function handle(MediaReader $reader): void
    {
        $path = $this->media->fullPath();
        if (!File::isFile($path)) {
            if ($this->derivative === MediaDerivative::Fingerprints) {
                $this->media->update(['bits_fingerprint' => '']);
            } else {
                Log::warning('Rebuild skipped an item whose file is missing', ['media_id' => $this->media->media_id, 'rebuild' => $this->derivative->value]);
            }

            return;
        }

        $reading = $reader->read($path, $this->media->media_type, $this->derivative);
        switch ($this->derivative) {
            case MediaDerivative::Thumbnails:
                $this->media->saveThumbnails($reading->thumbnails);
                break;
            case MediaDerivative::Fingerprints:
                if ($reading->fingerprint === null) {
                    Log::warning('Fingerprint could not be computed, so it was cleared', ['media_id' => $this->media->media_id, 'error' => $reading->problem]);
                }
                $this->media->update(['bits_fingerprint' => (string) $reading->fingerprint]);
                break;
            case MediaDerivative::Metadata:
                $this->media->update([...$reading->metadata, 'file_size' => (int) @filesize($path)]);
                break;
        }
    }
}
