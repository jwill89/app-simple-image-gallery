<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Deletes the file cache's expired entries. Laravel removes one only when
 * something asks for it again, and nothing asks again for a search nobody
 * repeats, so without this each one would stay on the disk for good.
 */
#[Description('Delete the expired entries of the file cache')]
#[Signature('gallery:sweep-cache')]
final class SweepCache extends Command
{
    /** An entry starts with its expiry, a Unix time of this many digits. */
    private const int EXPIRY_LENGTH = 10;

    public function handle(): int
    {
        $folder = config()->string('cache.stores.file.path');
        $swept = 0;
        foreach (File::isDirectory($folder) ? File::allFiles($folder) : [] as $file) {
            // An entry can go while this runs: a request that finds it expired deletes it.
            $expiry = @file_get_contents($file->getPathname(), length: self::EXPIRY_LENGTH);
            if (is_string($expiry) && preg_match('/^\d{10}$/', $expiry) === 1 && (int) $expiry <= now()->getTimestamp()) {
                $swept += (int) File::delete($file->getPathname());
            }
        }
        $this->info("Deleted {$swept} expired cache entries.");

        return self::SUCCESS;
    }
}
