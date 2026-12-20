<?php

declare(strict_types=1);

use App\Http\Requests\RegisterRequest;
use App\Models\DismissedDuplicate;
use App\Models\FavoriteList;
use App\Models\Media;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\getJson;

// `php artisan db:seed`: a new local database filled with made-up data, and the
// refusals that keep it from any other.

/** The folder a test seeds, which doesn't exist until something is made in it. */
function seedFolder(): string
{
    return dirname(config()->string('gallery.media_path'));
}

beforeEach(function (): void {
    $folder = sys_get_temp_dir() . '/gallery-seed-test-' . bin2hex(random_bytes(4));
    // A connection of its own: RefreshDatabase holds a transaction open on the default one.
    config([
        'database.connections.seeded' => [...config()->array('database.connections.sqlite'), 'database' => "{$folder}/gallery.db"],
        'gallery.media_path' => "{$folder}/media",
        'gallery.dupes_path' => "{$folder}/dupes",
    ]);
});

afterEach(function (): void {
    DB::setDefaultConnection('sqlite');
    DB::purge('seeded');
    File::deleteDirectory(seedFolder());
});

test('it makes the database, fills every page and refuses to run on it again', function (): void {
    command('db:seed --database=seeded')
        ->expectsOutputToContain('with 92 pictures, 45 tags and 6 accounts.')
        ->expectsOutputToContain('Sign in as "admin" (an admin) or "reader"')
        ->assertSuccessful();

    DB::setDefaultConnection('seeded');
    $admin = User::query()->where('username', 'admin')->firstOrFail();
    expect(Media::query()->where('media_type', 'image')->count())->toBe(88)
        ->and(Media::query()->where('media_type', 'video')->pluck('file_name')->all())->toBe(['bobbing-22.gif', 'bobbing-44.gif', 'bobbing-66.gif', 'bobbing-88.gif'])
        ->and(Media::query()->untagged()->count())->toBe(8)
        ->and(Media::query()->min('width'))->toBeGreaterThan(0)
        ->and(DismissedDuplicate::query()->count())->toBe(1)
        ->and(FavoriteList::query()->count())->toBe(11)
        ->and($admin->is_admin)->toBeTrue()
        ->and(Hash::check(DatabaseSeeder::PASSWORD, $admin->password))->toBeTrue()
        ->and($admin->defaultList()->media()->count())->toBe(18)
        ->and($admin->savedSearches()->count())->toBe(3)
        ->and($admin->blockedTags()->pluck('tag_name')->all())->toBe(['static'])
        ->and($admin->passkeys()->count())->toBe(2);

    // Each file is where the gallery serves it from, with both its thumbnails.
    foreach (Media::query()->get() as $item) {
        foreach ([$item->fullPath(), ...$item->thumbnailPaths()] as $file) {
            expect($file)->toBeReadableFile();
        }
    }

    // What the app's own forms would have refused.
    expect(Tag::query()->pluck('tag_name')->all())->each(fn($name) => $name->toBe(Tag::normalizeName((string) $name->value)))
        ->and(User::query()->pluck('username')->all())->each->toMatch(RegisterRequest::USERNAME_PATTERN);

    getJson('/api/duplicates/report')->assertOk()->assertJsonCount(3, 'matches');

    $database = seedFolder() . '/gallery.db';
    $before = md5_file($database);
    command('db:seed --database=seeded')->expectsOutputToContain("The database {$database} already holds data.")->assertFailed();
    expect(md5_file($database))->toBe($before);
});

test('it refuses a media folder with files in it, and makes nothing', function (): void {
    $media = config()->string('gallery.media_path');
    File::ensureDirectoryExists("{$media}/full");
    File::put("{$media}/full/mine.png", 'a picture');

    command('db:seed --database=seeded')->expectsOutputToContain("The media folder {$media} already holds files.")->assertFailed();

    expect(File::allFiles(seedFolder()))->toHaveCount(1);
});

test('it refuses outside local development, even with --force', function (string $environment): void {
    app()->detectEnvironment(static fn(): string => $environment);

    command('db:seed --force --database=seeded')->expectsOutputToContain("APP_ENV is \"{$environment}\". Nothing was changed.")->assertFailed();

    expect(is_dir(seedFolder()))->toBeFalse();
})->with(['production', 'staging']);
