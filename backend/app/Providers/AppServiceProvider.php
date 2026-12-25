<?php

declare(strict_types=1);

namespace App\Providers;

use App\Exceptions\ApiException;
use App\Models\DanbooruCategoryMapping;
use App\Models\DanbooruTagMapping;
use App\Models\FavoriteList;
use App\Models\Media;
use App\Models\Passkey;
use App\Models\SavedSearch;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\User;
use App\Services\Media\LocalMediaReader;
use App\Services\Media\MediaReader;
use App\Services\Media\SocketMediaReader;
use App\Support\ClientAddress;
use App\Support\HashedSessionHandler;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /** How many times one visitor may tag: each takes one tag off a picture, or adds a few. */
    public const int TAG_CHANGES_AN_HOUR = 300;

    public const int TAG_CHANGES_A_DAY = 1000;

    /** Where the media reader listens on the host; its socket unit's ListenStream. */
    private const string MEDIA_READER = 'unix:///run/gallery-media.sock';

    public function register(): void
    {
        // In production no media file is opened with ffmpeg or GD outside the media
        // reader's own process, even while that service is down.
        $this->app->bind(MediaReader::class, static fn(Application $app): MediaReader => $app->environment('production')
            ? new SocketMediaReader(self::MEDIA_READER)
            : $app->make(LocalMediaReader::class));

        // Passkeys go through PasskeyController, under /api with the rest; the
        // package's own routes would keep the challenge in a web session.
        Passkeys::ignoreRoutes();
        // Its passkeys keep their times in the gallery's form.
        Passkeys::usePasskeyModel(Passkey::class);
    }

    public function boot(): void
    {
        // config/cors.php and config/filesystems.php are read before
        // config/gallery.php, so they can't refer to it.
        config(['cors.allowed_origins' => config()->array('gallery.allowed_origins')]);
        config(['filesystems.links' => [public_path('media') => config()->string('gallery.media_path')]]);

        // The "database" session driver, with each session stored under the hash of
        // its id (HashedSessionHandler) in place of Laravel's own handler. The
        // session manager wraps the handler in the store, encrypted if configured.
        Session::extend('database', static function (Application $app): HashedSessionHandler {
            $connection = config('session.connection');

            return new HashedSessionHandler(new DatabaseSessionHandler(
                $app->make('db')->connection(is_string($connection) ? $connection : null),
                config()->string('session.table'),
                config()->integer('session.lifetime'),
                $app,
            ));
        });

        // Resources are the response body itself, as the contract has them, not
        // wrapped in { data: … }.
        JsonResource::withoutWrapping();

        // An id in a path is digits, and names a record that exists: anything
        // else is a 404 (ApiExceptionRenderer names the missing resource).
        $models = [
            'mediaId' => Media::class,
            'tagId' => Tag::class,
            'targetTagId' => Tag::class,
            'impliedTagId' => Tag::class,
            'categoryId' => TagCategory::class,
            'danbooruCategoryId' => DanbooruCategoryMapping::class,
            'mappingId' => DanbooruTagMapping::class,
            'userId' => User::class,
            'listId' => FavoriteList::class,
            'searchId' => SavedSearch::class,
            'passkeyId' => Passkey::class,
        ];
        foreach ($models as $parameter => $model) {
            Route::pattern($parameter, '[0-9]+');
            Route::model($parameter, $model);
        }

        // Every /api route: 120 requests a minute per visitor (an IPv4 address, or an
        // IPv6 /64: ClientAddress). A 429 says when to retry in Retry-After.
        RateLimiter::for('api', static fn(Request $request): Limit => self::limited(
            Limit::perMinute(120)->by(ClientAddress::key($request)),
            'Too many requests. Please wait a moment and try again.',
        ));

        // Anyone may tag, so one visitor could strip the tags from every picture:
        // this many changes keeps that slow enough to notice and undo, and is more
        // than tagging by hand comes to. An admin's aren't counted.
        RateLimiter::for('tagging', static function (Request $request): array|Limit {
            $user = $request->user();
            if ($user instanceof User && $user->is_admin) {
                return Limit::none();
            }
            $visitor = ClientAddress::key($request);
            $message = "You've changed a lot of tags. Please come back to it later.";

            return [
                self::limited(Limit::perHour(self::TAG_CHANGES_AN_HOUR)->by("hour:{$visitor}"), $message),
                self::limited(Limit::perDay(self::TAG_CHANGES_A_DAY)->by("day:{$visitor}"), $message),
            ];
        });

        // Each challenge is kept in a session, so a row of the database, until it
        // is answered or a day has passed.
        RateLimiter::for('passkey-options', static fn(Request $request): Limit => self::limited(
            Limit::perMinutes(5, 30)->by(ClientAddress::key($request)),
            'Too many sign-in attempts. Please wait a few minutes and try again.',
        ));

        // Queued Danbooru imports (ImportDanbooruTags): about one every two
        // seconds, so a bulk import can't hammer Danbooru.
        RateLimiter::for('danbooru', static fn(): Limit => Limit::perMinute(30));
    }

    /** A limit whose refusal is the API's 429, saying when to retry in Retry-After. */
    private static function limited(Limit $limit, string $message): Limit
    {
        return $limit->response(static fn(Request $request, array $headers) => ApiException::response('RateLimitExceeded', 429, $message, $headers));
    }
}
