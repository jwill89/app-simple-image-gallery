<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\DanbooruCategoryMapping;
use App\Models\DanbooruTagMapping;
use App\Models\DismissedDuplicate;
use App\Models\Media;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\User;
use App\Services\Duplicates\DuplicateScanner;
use App\Services\Duplicates\ScanSettings;
use App\Services\Media\MediaIngest;
use App\Support\Timestamp;
use GdImage;
use Illuminate\Console\ManuallyFailedException;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\ExecutableFinder;

/**
 * `php artisan db:seed` (`task db:seed`): a new local database, filled with made-up
 * data so that every page has something to show. It makes the file DB_DATABASE names,
 * migrates it, draws pictures into GALLERY_MEDIA_PATH and adds them as an upload is
 * added, then tags them and gives two accounts lists, searches and the rest.
 *
 * It runs only where APP_ENV is local (or testing), which --force doesn't change, and
 * only on an empty database with empty media and report folders: anything else is
 * refused before anything is written. The random seed is fixed, so every run makes the
 * same gallery, its dates counted back from today.
 */
class DatabaseSeeder extends Seeder
{
    /** What every seeded account signs in with. */
    public const string PASSWORD = 'made-up-data';

    private const int RANDOM_SEED = 20261219;

    /** How many pictures are drawn, the copies of some of them aside. */
    private const int PICTURES = 88;

    /** Name => color, description. The first is the one a new tag goes in unless told otherwise. */
    private const array CATEGORIES = [
        'General' => ['neutral', 'What is in the picture.'],
        'Artist' => ['rose', 'Who made it.'],
        'Character' => ['emerald', 'Who is in it, as Name (Series).'],
        'Source' => ['amber', 'The series it comes from.'],
        'Colors' => ['sky', 'The color most of it is.'],
        'Meta' => ['violet', 'About the file rather than the picture.'],
    ];

    private const array ARTISTS = ['paper lantern', 'inkwell fox', 'studio marmalade', 'northlight', 'tin whistle'];

    /** The tags outside General, by category; Painter's and the seeder's own others are General's. */
    private const array CATEGORY_TAGS = [
        'Artist' => self::ARTISTS,
        'Character' => ['bolt (tin town)', 'wisp (tin town)', 'dollop (jam isles)'],
        'Source' => ['tin town', 'jam isles'],
        'Colors' => ['blue theme', 'green theme', 'red theme', 'yellow theme'],
        'Meta' => ['animated', 'wallpaper', 'resaved', 'commission'],
    ];

    /** Tag => the tags it implies, some of which imply others in turn. */
    private const array IMPLICATIONS = [
        'blue sky' => ['sky'],
        'sunset' => ['sky'],
        'starry sky' => ['sky', 'night'],
        'crescent moon' => ['moon'],
        'full moon' => ['moon'],
        'moon' => ['night'],
        'sky' => ['outdoors'],
        'pine tree' => ['tree'],
        'tree' => ['outdoors'],
        'circles' => ['pattern'],
        'stripes' => ['pattern'],
        'tiles' => ['pattern'],
        'bolt (tin town)' => ['tin town', 'robot'],
        'wisp (tin town)' => ['tin town', 'ghost'],
        'dollop (jam isles)' => ['jam isles', 'slime'],
    ];

    /** Pictures (by number) that also exist as a copy, re-saved as a more compressed JPEG. */
    private const array RESAVED = [5, 23, 41, 60];

    private readonly Randomizer $random;

    private readonly Painter $painter;

    /** Midnight today, which every date counts back from. */
    private readonly Carbon $today;

    private readonly bool $ffmpeg;

    /** @var list<array{int, int}> Each re-saved picture's id and its copy's. */
    private array $resaved = [];

    public function __construct()
    {
        $this->random = new Randomizer(new Mt19937(self::RANDOM_SEED));
        $this->painter = new Painter($this->random);
        $this->today = now()->startOfDay();
        $this->ffmpeg = new ExecutableFinder()->find('ffmpeg') !== null;
    }

    public function run(): void
    {
        $database = $this->prepareDatabase();

        $categories = $this->categories();
        $tags = $this->tags($categories);
        $this->implications($tags);
        $this->danbooruRules($categories);
        $media = $this->media($tags);
        $this->duplicates();
        $this->accounts($tags, $media);
        $this->linkMedia();

        $this->command?->getOutput()->writeln([
            '',
            "Made {$database} with " . count($media) . ' pictures, ' . count($tags) . ' tags and ' . User::query()->count() . ' accounts.',
            'Sign in as "admin" (an admin) or "reader", with the password "' . self::PASSWORD . '".',
        ]);
    }

    /**
     * Refuse anything but an empty local gallery, changing nothing; then make the
     * database file if there is none, and migrate it.
     *
     * @return string The database's file.
     */
    private function prepareDatabase(): string
    {
        if (!app()->environment('local', 'testing')) {
            throw new ManuallyFailedException('The made-up data is for local development, and APP_ENV is "' . app()->environment() . '". Nothing was changed.');
        }

        $connection = config()->string('database.default');
        $database = config()->string("database.connections.{$connection}.database");
        $file = $database !== ':memory:';

        $inTheWay = [];
        if ((!$file || is_file($database)) && $this->holdsRows()) {
            $inTheWay[] = "The database {$database} already holds data.";
        }
        foreach (['media_path' => 'media', 'dupes_path' => 'duplicate report'] as $setting => $name) {
            $folder = config()->string("gallery.{$setting}");
            if (is_dir($folder) && Finder::create()->files()->in($folder)->hasResults()) {
                $inTheWay[] = "The {$name} folder {$folder} already holds files.";
            }
        }
        if ($inTheWay !== []) {
            throw new ManuallyFailedException(implode(' ', $inTheWay) . ' Nothing was changed: move or delete what is there first, or name others in .env.');
        }

        if ($file && !is_file($database)) {
            File::ensureDirectoryExists(dirname($database));
            File::put($database, '');
        }
        Artisan::call('migrate', ['--database' => $connection, '--force' => true]);

        return $database;
    }

    /** Whether any table but the migrations' own has a row. */
    private function holdsRows(): bool
    {
        return array_any(
            Schema::getTableListing(schemaQualified: false),
            static fn(string $table): bool => $table !== 'migrations' && DB::table($table)->exists(),
        );
    }

    /** @return array<string, TagCategory> By name. */
    private function categories(): array
    {
        $categories = [];
        foreach (self::CATEGORIES as $name => [$color, $description]) {
            $categories[$name] = TagCategory::query()->create(['category_name' => $name, 'color' => $color, 'description' => $description, 'sort_order' => count($categories)]);
        }

        return $categories;
    }

    /**
     * @param array<string, TagCategory> $categories
     * @return array<string, Tag> By name.
     */
    private function tags(array $categories): array
    {
        $general = [
            ...array_keys(self::IMPLICATIONS), ...array_merge(...array_values(self::IMPLICATIONS)),
            'sun', 'clouds', 'mountains', 'sea', 'house', 'flowers', 'simple background', 'static', 'lighthouse',
        ];
        $named = [...self::CATEGORY_TAGS, 'General' => array_diff(array_unique($general), ...array_values(self::CATEGORY_TAGS))];
        $tags = [];
        foreach ($named as $category => $names) {
            foreach ($names as $name) {
                $tags[$name] = Tag::query()->create(['tag_name' => Tag::normalizeName($name), 'category_id' => $categories[$category]->category_id]);
            }
        }

        return $tags;
    }

    /** @param array<string, Tag> $tags */
    private function implications(array $tags): void
    {
        foreach (self::IMPLICATIONS as $name => $implied) {
            foreach ($implied as $other) {
                $tags[$name]->imply($tags[$other]);
            }
        }
    }

    /**
     * The pictures, oldest first, a day or two apart. Most are tagged; every
     * eleventh is left for someone to tag.
     *
     * @param array<string, Tag> $tags
     * @return list<Media>
     */
    private function media(array $tags): array
    {
        $characters = array_keys(Painter::CHARACTERS);
        $time = $this->today->copy()->subDays(160)->getTimestamp();
        $media = [];
        for ($number = 1; $number <= self::PICTURES; $number++) {
            $time += $this->random->getInt(20, 60) * 3600;
            [$width, $height] = [[960, 640], [640, 960], [800, 800], [1200, 675]][$this->random->getInt(0, 3)];

            if ($number % 22 === 0) {
                $character = $characters[intdiv($number, 22) % 3];
                $item = $this->ingest(sprintf('bobbing-%02d.gif', $number), $time, $this->painter->animation($character, 180 + $number));
                $names = ['animated', 'simple background', $character];
            } else {
                [$kind, [$image, $names]] = match (true) {
                    $number % 29 === 0 => ['static', $this->painter->noise($width, $height)],
                    $number % 4 === 0 => ['pattern', $this->painter->pattern($width, $height)],
                    $number % 5 === 0 => ['portrait', $this->painter->character($characters[$this->random->getInt(0, 2)], $width, $height)],
                    default => ['landscape', $this->painter->landscape($width, $height)],
                };
                $extension = ['png', 'jpg', 'webp'][$number % 3];
                $item = $this->ingest(sprintf('%s-%02d.%s', $kind, $number, $extension), $time, self::encoded($image, $extension, 90));
                if ($width === 1200) {
                    $names[] = 'wallpaper';
                }
                if (in_array($number, self::RESAVED, true)) {
                    $copy = $this->ingest(sprintf('%s-%02d-resaved.jpg', $kind, $number), $time + 5400, self::encoded($image, 'jpg', 60));
                    $copy->addTags([$tags['resaved']->tag_id]);
                    $this->resaved[] = [$item->media_id, $copy->media_id];
                    $media[] = $copy;
                }
            }

            if ($number % 11 !== 1) {
                $names[] = self::ARTISTS[$this->random->getInt(0, count(self::ARTISTS) - 1)];
                $item->addTags(array_map(static fn(string $name): int => $tags[$name]->tag_id, $names));
            }
            $media[] = $item;
        }

        return $media;
    }

    /** Add one file to the gallery, its thumbnails made by GD where ffmpeg isn't installed. */
    private function ingest(string $fileName, int $time, string $bytes): Media
    {
        $path = config()->string('gallery.media_path') . '/full/' . $fileName;
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $bytes);
        touch($path, $time);

        $item = app(MediaIngest::class)->add($path, $fileName, md5($bytes), $time, thumbnails: $this->ffmpeg);
        if (!File::exists($item->thumbnailPaths()[1])) {
            $image = imagecreatefromstring($bytes);
            if ($image === false) {
                throw new RuntimeException("GD can't read {$fileName}, which it has just written.");
            }
            foreach (array_combine($item->thumbnailPaths(), [200, 400]) as $thumbnail => $size) {
                File::ensureDirectoryExists(dirname($thumbnail));
                File::put($thumbnail, self::encoded(Painter::fitted($image, $size), 'webp', 80));
            }
        }

        return $item;
    }

    private static function encoded(GdImage $image, string $extension, int $quality): string
    {
        ob_start();
        match ($extension) {
            'png' => imagepng($image),
            'jpg' => imagejpeg($image, null, $quality),
            default => imagewebp($image, null, $quality),
        };

        return (string) ob_get_clean();
    }

    /**
     * What a Danbooru import turns Danbooru's categories and tag names into.
     *
     * @param array<string, TagCategory> $categories
     */
    private function danbooruRules(array $categories): void
    {
        foreach ([[0, 'general', 'General'], [1, 'artist', 'Artist'], [3, 'copyright', 'Source'], [4, 'character', 'Character'], [5, 'meta', 'Meta']] as [$id, $name, $gallery]) {
            DanbooruCategoryMapping::query()->create(['danbooru_category_id' => $id, 'danbooru_category_name' => $name, 'gallery_category_id' => $categories[$gallery]->category_id]);
        }
        foreach (['flower' => 'flowers', 'conifer' => 'pine tree', 'cloudy_sky' => 'clouds', 'star_(sky)' => 'starry sky'] as $name => $gallery) {
            DanbooruTagMapping::query()->create(['danbooru_tag' => $name, 'gallery_tag' => $gallery]);
        }
    }

    /** Dismiss one of the re-saved pairs, then scan, which leaves the others for the Duplicates page. */
    private function duplicates(): void
    {
        [$original, $copy] = $this->resaved[0];
        DismissedDuplicate::query()->insert(['media_id_1' => $original, 'media_id_2' => $copy, 'dismissed_at' => Timestamp::of($this->today)]);

        app(DuplicateScanner::class)->run(ScanSettings::fromConfig());
    }

    /**
     * Two accounts with everything an account keeps, an admin's and an ordinary
     * one's, and a few more for the Users page.
     *
     * @param array<string, Tag> $tags
     * @param list<Media> $media
     */
    private function accounts(array $tags, array $media): void
    {
        $accounts = [];
        foreach (['admin' => 150, 'reader' => 120, 'juniper' => 64, 'marble' => 33, 'finch' => 12, 'tumbleweed' => 2] as $username => $days) {
            $user = User::query()->make(['username' => $username, 'password' => self::PASSWORD, 'is_admin' => $username === 'admin']);
            $user->forceFill(['created_at' => $this->today->copy()->subDays($days)])->save();
            $user->defaultList();
            $accounts[$username] = $user;
        }

        $ids = array_map(static fn(Media $item): int => $item->media_id, $media);
        foreach (['admin' => ['Wallpapers', 'To print'], 'reader' => ['Evening skies', 'Robots and ghosts', 'For the hallway']] as $username => $lists) {
            $user = $accounts[$username];
            $user->defaultList()->media()->attach($this->picked($ids, 18));
            foreach ($lists as $name) {
                $user->favoriteLists()->create(['name' => $name])->media()->attach($this->picked($ids, $this->random->getInt(5, 12)));
            }
            foreach (['Sunsets by the sea' => 'sunset,sea', 'Nights without a moon' => 'night,-moon', 'Still to tag' => 'untagged'] as $name => $query) {
                $user->savedSearches()->create(['name' => $name, 'query' => $query]);
            }
            $user->blockedTags()->attach($tags['static']->tag_id);
            // Windows Hello's and Google Password Manager's ids. No one holds these passkeys' keys.
            foreach (['Desk computer' => '08987058-cadc-4b81-b6e1-30de50dcbe96', 'Phone' => 'ea9b8d66-4d01-1d21-3ce4-b6b48cb575d4'] as $name => $aaguid) {
                $user->passkeys()->make()->forceFill([
                    'name' => $name,
                    'credential_id' => Base64UrlSafe::encodeUnpadded($this->random->getBytes(16)),
                    'credential' => ['aaguid' => $aaguid],
                    'created_at' => $this->today->copy()->subDays(40),
                    'last_used_at' => $name === 'Phone' ? $this->today->copy()->subDays(3) : null,
                ])->save();
            }
        }
    }

    /**
     * $count of these ids, each with the day it was added.
     *
     * @param list<int> $ids
     * @return array<int, array{added_at: string}>
     */
    private function picked(array $ids, int $count): array
    {
        $picked = [];
        foreach (array_slice($this->random->shuffleArray($ids), 0, $count) as $id) {
            $picked[$id] = ['added_at' => Timestamp::of($this->today->copy()->subHours($this->random->getInt(1, 1000)))];
        }

        return $picked;
    }

    /** Link public/media to the media folder, as a server does, unless something is there. */
    private function linkMedia(): void
    {
        if (!app()->environment('local')) {
            return;
        }
        $link = public_path('media');
        if (!file_exists($link)) {
            Artisan::call('storage:link');
        } elseif (realpath($link) !== realpath(config()->string('gallery.media_path'))) {
            $this->command?->warn('public/media leads to another folder, so the pictures won\'t show: remove it, then run php artisan storage:link.');
        }
    }
}
