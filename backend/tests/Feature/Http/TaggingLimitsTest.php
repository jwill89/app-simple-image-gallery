<?php

declare(strict_types=1);

use App\Http\Controllers\Api\MediaTagController;
use App\Models\Media;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\ContractFixtureSeeder;

use function Pest\Laravel\seed;

// Anyone may tag, within limits: how many tags one request adds, and how many
// changes one visitor makes in an hour and in a day.

beforeEach(function (): void {
    seed(ContractFixtureSeeder::class);
});

/** Count this many tag changes against the tests' visitor, in one of the limit's windows. */
function changedTags(string $window, int $times, int $seconds): void
{
    RateLimiter::increment(md5("tagging{$window}:127.0.0.1"), $seconds, $times);
}

test('one request adds at most 50 tags', function (): void {
    $before = Media::query()->findOrFail(1)->sortedTags()->count();

    fromGallery()->patchJson('/api/media/1/tags', ['tagIds' => range(1, MediaTagController::MAX_TAGS + 1)])
        ->assertUnprocessable()
        ->assertJsonPath('type', problemType('InvalidTagList'))
        ->assertJsonPath('detail', 'Add at most 50 tags at a time.');

    expect(Media::query()->findOrFail(1)->sortedTags()->count())->toBe($before);
});

test('a visitor\'s tag changes stop at the hour\'s limit, and at the day\'s', function (string $window, int $limit, int $seconds): void {
    changedTags($window, $limit - 1, $seconds);
    fromGallery()->patchJson('/api/media/1/tags', ['tagIds' => [16]])->assertOk();

    $refused = fromGallery()->deleteJson('/api/media/1/tags/16')
        ->assertStatus(429)
        ->assertJsonPath('type', problemType('RateLimitExceeded'));
    expect((int) $refused->headers->get('Retry-After'))->toBeGreaterThan(60)
        ->and(Media::query()->findOrFail(1)->sortedTags()->pluck('tag_id'))->toContain(16);

    // Everything else still answers.
    fromGallery()->getJson('/api/media/1/tags')->assertOk();
})->with([
    'hour' => ['hour', AppServiceProvider::TAG_CHANGES_AN_HOUR, 3600],
    'day' => ['day', AppServiceProvider::TAG_CHANGES_A_DAY, 86_400],
]);

test('an admin\'s tagging isn\'t counted, any other account\'s is', function (): void {
    changedTags('hour', AppServiceProvider::TAG_CHANGES_AN_HOUR, 3600);

    asAdmin()->patchJson('/api/media/1/tags', ['tagIds' => [16]])->assertOk();
    asAccount()->patchJson('/api/media/1/tags', ['tagIds' => [16]])->assertStatus(429);
});

test('a visitor gets 30 passkey challenges in five minutes', function (): void {
    for ($i = 0; $i < 30; $i++) {
        fromGallery()->postJson('/api/auth/passkey/options')->assertOk();
    }

    fromGallery()->postJson('/api/auth/passkey/options')->assertStatus(429)->assertJsonPath('type', problemType('RateLimitExceeded'));
});
