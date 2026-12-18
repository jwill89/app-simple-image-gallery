<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Who may call each API route. A route named in neither list below is an admin's:
// it must refuse a stranger and an ordinary account, so one added without its guard
// fails here until it is listed on purpose.

/** Anyone's, signed in or not. */
const PUBLIC_ROUTES = [
    'GET api/auth/config',
    'GET api/auth/session',
    'GET api/danbooru/category-mappings',
    'GET api/danbooru/tag-mappings',
    'GET api/docs',
    'GET api/duplicates/report',
    'GET api/media',
    'GET api/media/count',
    'GET api/media/random',
    'GET api/media/tag-imports',
    'GET api/media/{mediaId}',
    'GET api/media/{mediaId}/tags',
    'GET api/openapi.json',
    'GET api/tag-categories',
    'GET api/tag-implications',
    'GET api/tags',
    'GET api/tags/{tagId}',
    'GET api/version',
    'POST api/auth/login',
    'POST api/auth/passkey',
    'POST api/auth/passkey/options',
    'POST api/auth/register',
    // A read that is a POST only to carry a long list of ids.
    'POST api/media/by-ids',
    // Anyone may tag.
    'DELETE api/media/{mediaId}/tags/{tagId}',
    'PATCH api/media/{mediaId}/tags',
];

/** Any signed-in account's, over its own things alone. */
const ACCOUNT_ROUTES = [
    'DELETE api/account',
    'DELETE api/account/blocked-tags/{tagId}',
    'DELETE api/account/passkeys/{passkeyId}',
    'DELETE api/auth/session',
    'DELETE api/lists/{listId}',
    'DELETE api/lists/{listId}/media/{mediaId}',
    'DELETE api/saved-searches/{searchId}',
    'GET api/account/blocked-tags',
    'GET api/account/passkeys',
    'GET api/lists',
    'GET api/lists/{listId}/ids',
    'GET api/lists/{listId}/media',
    'GET api/media/{mediaId}/lists',
    'GET api/saved-searches',
    'PATCH api/account/passkeys/{passkeyId}',
    'PATCH api/account/password',
    'PATCH api/lists/{listId}',
    'PATCH api/saved-searches/{searchId}',
    'POST api/account/passkeys',
    'POST api/account/passkeys/options',
    'POST api/lists',
    'POST api/lists/{listId}/media',
    'POST api/saved-searches',
    'PUT api/account/blocked-tags/{tagId}',
    'PUT api/lists/{listId}/media/{mediaId}',
];

/** @return list<string> Every API route, as "METHOD path". */
function apiRoutes(): array
{
    $routes = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (str_starts_with($route->uri(), 'api/')) {
            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                $routes[] = "{$method} {$route->uri()}";
            }
        }
    }

    return $routes;
}

/** @return array{string, string} A route's method, and a path for it with every id 1. */
function callTo(string $route): array
{
    [$method, $uri] = explode(' ', $route, 2);

    return [$method, '/' . preg_replace('/\{[^}]+\}/', '1', $uri)];
}

test('every route but the public ones refuses a stranger', function (): void {
    foreach (array_diff(apiRoutes(), PUBLIC_ROUTES) as $route) {
        [$method, $path] = callTo($route);
        expect(fromGallery()->json($method, $path)->baseResponse->getStatusCode())->toBe(401, $route);
    }
});

test('every other route but an account\'s own refuses an ordinary account', function (): void {
    foreach (array_diff(apiRoutes(), PUBLIC_ROUTES, ACCOUNT_ROUTES) as $route) {
        [$method, $path] = callTo($route);
        expect(asAccount()->json($method, $path)->baseResponse->getStatusCode())->toBe(403, $route);
    }
});

test('the lists name routes that exist', function (): void {
    expect(array_values(array_diff([...PUBLIC_ROUTES, ...ACCOUNT_ROUTES], apiRoutes())))->toBe([]);
});
