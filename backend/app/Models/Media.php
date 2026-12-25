<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\CacheGroup;
use App\Support\Links;
use App\Support\ResponseCache;
use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * An image or a video (animated GIFs count as video). Its file lives under
 * media/full/ and its thumbnails under media/thumbs/; width, height, duration
 * and file_size are read from the file at ingest. file_time is a timestamp in
 * the stored form (App\Support\Timestamp), kept as that text: the listings
 * order by it and their cursors compare it as text.
 *
 * @property int $media_id
 * @property string $file_time
 */
#[Table(name: 'media', key: 'media_id', timestamps: false)]
#[Fillable(['media_type', 'file_name', 'file_time', 'hash', 'bits_fingerprint', 'width', 'height', 'duration', 'file_size'])]
class Media extends Model
{
    /** @use HasFactory<MediaFactory> */
    use HasFactory;

    /** Extensions of still images. A GIF is one unless it is animated. */
    public const array IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tiff', 'tif', 'avif'];

    public const array VIDEO_EXTENSIONS = ['mp4', 'webm', 'mov', 'avi', 'mkv', 'flv', 'wmv', 'm4v'];

    /** Whether the gallery takes a file of this name: an image or video extension, in any case. */
    public static function isSupportedFile(string $fileName): bool
    {
        return in_array(strtolower(pathinfo($fileName, PATHINFO_EXTENSION)), [...self::IMAGE_EXTENSIONS, ...self::VIDEO_EXTENSIONS], true);
    }

    /**
     * Whether a file is an image or a video, by its extension: an animated GIF
     * is a video, and so is anything that isn't an image.
     */
    public static function typeOf(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === 'gif') {
            return self::isAnimatedGif($path) ? 'video' : 'image';
        }

        return in_array($extension, self::IMAGE_EXTENSIONS, true) ? 'image' : 'video';
    }

    /**
     * A random item, or null when there are none.
     *
     * The threshold is picked once, by a scalar subquery, and the first row at
     * or after it is found by an index seek. `ORDER BY RANDOM()` would sort the
     * whole table, and `media_id >= ABS(RANDOM()) % MAX(media_id)` re-evaluates
     * RANDOM() per row, which scans and skews. RANDOM() is masked to 63 bits so
     * no ABS() can overflow. Rows after a gap left by a delete are slightly
     * more likely, which is fine for a gallery's "random". Media carrying any
     * of $hiddenTags (an account's blocked tags) is never picked.
     *
     * @param list<int> $hiddenTags
     */
    public static function pickRandom(array $hiddenTags = []): ?self
    {
        return self::query()
            ->hidingTags($hiddenTags)
            ->where('media_id', '>=', DB::raw('(SELECT (RANDOM() & 9223372036854775807) % MAX(media_id) FROM media)'))
            ->orderBy('media_id')
            ->first()
            // Past the last item the account may see: start again from the first.
            ?? self::query()->hidingTags($hiddenTags)->orderBy('media_id')->first();
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'media_tags', 'media_id', 'tag_id');
    }

    /**
     * Its tags in display order: by their category's sort order, then name.
     *
     * @return Collection<int, Tag>
     */
    public function sortedTags(): Collection
    {
        return $this->tags()
            ->leftJoin('tag_categories', 'tag_categories.category_id', '=', 'tags.category_id')
            ->orderBy('tag_categories.sort_order')
            ->orderBy('tags.tag_name')
            ->get(['tags.*']);
    }

    /**
     * Apply these tags and every tag they imply. Tags it has already stay.
     *
     * @param list<int> $tagIds
     */
    public function addTags(array $tagIds): void
    {
        $this->attachTags(Tag::withImplied($tagIds));
    }

    /**
     * Apply exactly these tags, not what they imply (a Danbooru import's).
     * Tags it has already stay.
     *
     * @param list<int> $tagIds
     */
    public function attachTags(array $tagIds): void
    {
        Links::add($this->tags(), $tagIds);
        self::tagsChanged();
    }

    /** Take one tag off. What it implies stays, and one it hasn't got is no error. */
    public function removeTag(Tag $tag): void
    {
        $this->tags()->detach($tag->tag_id);
        self::tagsChanged();
    }

    /** The full-size file, served at /media/full/<file_name>. */
    public function fullPath(): string
    {
        return config()->string('gallery.media_path') . '/full/' . $this->file_name;
    }

    /**
     * The 200px and 400px WebP thumbnails, <base>.webp and <base>@2x.webp.
     *
     * @return list<string>
     */
    public function thumbnailPaths(): array
    {
        $base = config()->string('gallery.media_path') . '/thumbs/' . pathinfo($this->file_name, PATHINFO_FILENAME);

        return ["{$base}.webp", "{$base}@2x.webp"];
    }

    /**
     * Store its thumbnails, the files' contents in thumbnailPaths()' order. An
     * empty one, which couldn't be made, leaves the thumbnail it has.
     *
     * @param list<string> $thumbnails
     */
    public function saveThumbnails(array $thumbnails): void
    {
        foreach (array_filter($thumbnails, static fn(string $thumbnail): bool => $thumbnail !== '') as $index => $thumbnail) {
            $path = $this->thumbnailPaths()[$index];
            File::ensureDirectoryExists(dirname($path));
            File::put($path, $thumbnail);
        }
    }

    /**
     * Newest first, as every listing is: by ingest time, then id.
     *
     * @param Builder<self> $query
     */
    #[Scope]
    protected function newestFirst(Builder $query): void
    {
        $query->orderByDesc('file_time')->orderByDesc('media_id');
    }

    /**
     * Media carrying every tag in $include and none in $exclude: the tag
     * search. Either list may be empty.
     *
     * @param Builder<self> $query
     * @param list<int> $include
     * @param list<int> $exclude
     */
    #[Scope]
    protected function taggedWith(Builder $query, array $include, array $exclude = []): void
    {
        if ($include !== []) {
            // (media_id, tag_id) is media_tags' primary key, so a row per
            // included tag means media carrying all of them.
            $query->whereIn('media.media_id', DB::table('media_tags')
                ->select('media_id')
                ->whereIn('tag_id', $include)
                ->groupBy('media_id')
                ->havingRaw('COUNT(*) = ?', [count($include)]));
        }
        if ($exclude !== []) {
            $query->whereNotIn('media.media_id', DB::table('media_tags')->select('media_id')->whereIn('tag_id', $exclude));
        }
    }

    /**
     * Leaves out media carrying any of these tags: what an account has
     * blocked (User::blockedTagIds()). An empty list leaves everything in.
     *
     * @param Builder<self> $query
     * @param list<int> $tagIds
     */
    #[Scope]
    protected function hidingTags(Builder $query, array $tagIds): void
    {
        if ($tagIds !== []) {
            $query->whereNotIn('media.media_id', DB::table('media_tags')->select('media_id')->whereIn('tag_id', $tagIds));
        }
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function untagged(Builder $query): void
    {
        $query->whereNotExists(DB::table('media_tags')->whereColumn('media_tags.media_id', 'media.media_id'));
    }

    /**
     * More than one frame: a GIF has a Graphic Control Extension (0x21 0xF9
     * 0x04) per frame. Read in chunks, and only until a second one turns up.
     */
    private static function isAnimatedGif(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }

        $frames = 0;
        while (!feof($handle) && $frames < 2) {
            $chunk = fread($handle, 524288);
            if ($chunk === false) {
                break;
            }
            $frames += substr_count($chunk, "\x21\xF9\x04");
        }
        fclose($handle);

        return $frames > 1;
    }

    /**
     * A tag link changed, which the media listings (tag search) and the tag
     * lists (usage counts) both show. Links aren't models, so they say so here.
     */
    public static function tagsChanged(): void
    {
        app(ResponseCache::class)->bump(CacheGroup::Media, CacheGroup::Tags);
    }

    protected static function booted(): void
    {
        // Every write shows in the cached listings, so it clears them itself:
        // no caller has to remember to.
        static::saved(static function (): void {
            app(ResponseCache::class)->bump(CacheGroup::Media);
        });
        // Its tag links go with the row (ON DELETE CASCADE); its files go here.
        static::deleted(static function (self $media): void {
            File::delete([$media->fullPath(), ...$media->thumbnailPaths()]);
            self::tagsChanged();
        });
    }

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'duration' => 'float',
            'file_size' => 'integer',
        ];
    }
}
