<?php

declare(strict_types=1);

use App\Models\Media;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\TestImages;

// gallery:locations lists the photos whose files hold a GPS position.

beforeEach(function (): void {
    $root = sys_get_temp_dir() . '/gallery-locations-test-' . bin2hex(random_bytes(4));
    config(['gallery.media_path' => "{$root}/media"]);
    File::ensureDirectoryExists("{$root}/media/full");
});

afterEach(function (): void {
    File::deleteDirectory(dirname(config()->string('gallery.media_path')));
});

/** An item whose file holds $content. */
function photo(string $name, string $content, string $type = 'image'): Media
{
    File::put(config()->string('gallery.media_path') . "/full/{$name}", $content);

    return Media::factory()->create(['file_name' => $name, 'media_type' => $type]);
}

test('it lists the photos that hold a position by id and name, never the place, and changes nothing', function (): void {
    $beach = photo('beach.jpg', TestImages::jpeg("Exif\0\0" . TestImages::exif()));
    photo('studio.jpg', TestImages::jpeg());
    $edited = photo('edited.png', TestImages::png('iTXt', "XML:com.adobe.xmp\0\0\0\0\0" . TestImages::xmp()));
    photo('clip.mp4', TestImages::xmp(), 'video');
    $rows = DB::table('media')->get()->toArray();
    $hashes = static fn(): array => array_map(static fn(SplFileInfo $file): string => (string) md5_file($file->getPathname()), File::allFiles(config()->string('gallery.media_path')));
    $files = $hashes();
    DB::enableQueryLog();

    $status = Artisan::call('gallery:locations');

    expect($status)->toBe(0)
        ->and(Artisan::output())->toBe(implode(PHP_EOL, [
            "#{$beach->media_id}  beach.jpg",
            "#{$edited->media_id}  edited.png",
            'Location data in 2 of the 3 photo(s) read.',
            '',
        ]))
        ->and(array_filter(array_column(DB::getQueryLog(), 'query'), static fn(mixed $query): bool => !is_string($query) || !str_starts_with($query, 'select')))->toBe([])
        ->and(DB::table('media')->get()->toArray())->toEqual($rows)
        ->and($hashes())->toBe($files);
});

test('it says so when no photo holds one', function (): void {
    photo('studio.jpg', TestImages::jpeg());

    command('gallery:locations')->expectsOutput('No location data in any of the 1 photo(s) read.')->assertSuccessful();
});

test('a photo it couldn\'t read is named, not counted as holding none', function (): void {
    photo('studio.jpg', TestImages::jpeg());
    $gone = Media::factory()->create(['file_name' => 'gone.jpg', 'media_type' => 'image']);

    command('gallery:locations')
        ->expectsOutput("#{$gone->media_id}  gone.jpg: not checked, its file is missing or can't be read.")
        ->expectsOutput('No location data in any of the 1 photo(s) read.')
        ->assertSuccessful();
});

test('a wrong media path is refused, rather than answered with none', function (): void {
    config(['gallery.media_path' => sys_get_temp_dir() . '/gallery-locations-test-none/media']);

    command('gallery:locations')->expectsOutputToContain('Check GALLERY_MEDIA_PATH; no photo was read.')->assertFailed();
});
