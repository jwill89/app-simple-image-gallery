<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Media;
use App\Services\Media\LocationData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Lists the photos whose files hold a GPS position. The gallery keeps each
 * original as it came, that position included (AGENTS.md §13), so this is how to
 * see which ones have one. It changes nothing, and never prints the position.
 * Videos aren't looked at.
 */
#[Description('List the photos whose files hold location data, by id and file name (changes nothing)')]
#[Signature('gallery:locations')]
final class FindLocations extends Command
{
    public function handle(LocationData $location): int
    {
        $folder = config()->string('gallery.media_path') . '/full';
        if (!File::isDirectory($folder)) {
            $this->error("{$folder} is not a folder. Check GALLERY_MEDIA_PATH; no photo was read.");

            return self::FAILURE;
        }

        $read = 0;
        $found = 0;
        foreach (Media::query()->select(['media_id', 'file_name'])->where('media_type', 'image')->lazyById() as $media) {
            $hasLocation = $location->isIn($media->fullPath());
            if ($hasLocation === null) {
                $this->warn("#{$media->media_id}  {$media->file_name}: not checked, its file is missing or can't be read.");

                continue;
            }
            $read++;
            if ($hasLocation) {
                $found++;
                $this->line("#{$media->media_id}  {$media->file_name}");
            }
        }

        $this->info($found === 0
            ? "No location data in any of the {$read} photo(s) read."
            : "Location data in {$found} of the {$read} photo(s) read.");

        return self::SUCCESS;
    }
}
