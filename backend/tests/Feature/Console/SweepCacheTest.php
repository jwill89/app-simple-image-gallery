<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\travel;

// gallery:sweep-cache, on a file cache of its own.

beforeEach(function (): void {
    $folder = sys_get_temp_dir() . '/gallery-cache-' . bin2hex(random_bytes(4));
    config(['cache.stores.file.path' => $folder, 'cache.stores.file.lock_path' => $folder]);
    Cache::forgetDriver('file');
});

afterEach(function (): void {
    File::deleteDirectory(config()->string('cache.stores.file.path'));
});

test('it deletes the entries past their time, and no others', function (): void {
    $cache = Cache::store('file');
    $cache->put('a search nobody repeats', 'x', 30);
    $cache->put('still good', 'y', 600);
    $cache->forever('kept', 'z');
    File::put(config()->string('cache.stores.file.path') . '/.gitignore', "*\n");

    travel(2)->minutes();
    command('gallery:sweep-cache')->expectsOutputToContain('Deleted 1 expired')->assertSuccessful();

    expect($cache->get('still good'))->toBe('y')
        ->and($cache->get('kept'))->toBe('z')
        ->and(File::allFiles(config()->string('cache.stores.file.path')))->toHaveCount(2)
        ->and(File::exists(config()->string('cache.stores.file.path') . '/.gitignore'))->toBeTrue();
});

test('a cache that was never written has nothing to sweep', function (): void {
    command('gallery:sweep-cache')->expectsOutputToContain('Deleted 0 expired')->assertSuccessful();
});
