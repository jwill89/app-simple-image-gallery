<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\Tag;
use App\Models\User;
use Tests\Support\ContractFixtureSeeder;

use function Pest\Laravel\seed;

// Every endpoint that takes ids in its body, sent something that isn't one: refused, never an
// error, whoever may ask.

beforeEach(function (): void {
    seed(ContractFixtureSeeder::class);
});

dataset('not an id', [
    // What JSON's 9223372036854775808 arrives as.
    'a number too large' => 9223372036854775808,
    'an object' => [['id' => 1]],
    'text' => 'x',
    'true' => true,
]);

test('a list of ids with anything else in it is refused, and nothing is done', function (mixed $id): void {
    $media = Media::query()->count();
    $tags = Media::query()->findOrFail(1)->sortedTags()->count();
    $owner = User::factory()->create();
    $list = $owner->defaultList()->list_id;

    fromGallery()->patchJson('/api/media/1/tags', ['tagIds' => [16, $id]])->assertUnprocessable()->assertJsonPath('type', problemType('InvalidTagList'));
    fromGallery()->postJson('/api/media/by-ids', ['ids' => [1, $id]])->assertUnprocessable()->assertJsonPath('type', problemType('InvalidInput'));
    asAccount($owner)->postJson("/api/lists/{$list}/media", ['mediaIds' => [1, $id]])->assertUnprocessable()->assertJsonPath('type', problemType('InvalidInput'));
    asAdmin()->postJson('/api/media/bulk-delete', ['mediaIds' => [1, $id]])->assertUnprocessable()->assertJsonPath('type', problemType('InvalidInput'));

    expect(Media::query()->count())->toBe($media)
        ->and(Media::query()->findOrFail(1)->sortedTags()->count())->toBe($tags);
    asAccount($owner)->getJson("/api/lists/{$list}/ids")->assertExactJson([]);
})->with('not an id');

test('an id that isn\'t one is refused', function (mixed $id): void {
    asAdmin()->postJson('/api/duplicates/dismissals', ['mediaId1' => 1, 'mediaId2' => $id])->assertUnprocessable()->assertJsonPath('type', problemType('InvalidInput'));
    asAdmin()->postJson('/api/tag-implications', ['tagId' => 1, 'impliedTagId' => $id])->assertUnprocessable()->assertJsonPath('type', problemType('InvalidTagID'));
    asAdmin()->postJson('/api/tags/1/migrate', ['targetTagId' => $id])->assertUnprocessable()->assertJsonPath('type', problemType('InvalidTagID'));
    asAdmin()->postJson('/api/media/1/danbooru-tags', ['danbooruPostId' => $id])->assertUnprocessable()->assertJsonPath('errors.0.location', 'body.danbooruPostId');

    expect(Tag::query()->find(1)?->media()->count())->toBeGreaterThan(0);
})->with('not an id');
