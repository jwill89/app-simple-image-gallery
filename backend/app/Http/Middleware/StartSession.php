<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\HashedSessionHandler;
use Illuminate\Session\Middleware\StartSession as LaravelStartSession;
use Override;

/**
 * Laravel's session, without a row for a visitor whose session holds nothing.
 * Laravel stores one on every request that brings no session, so a visitor who
 * keeps no cookies could add a row to the database with each request. A row is
 * written once there is something to keep: a sign-in, or a passkey's challenge.
 */
final class StartSession extends LaravelStartSession
{
    /** What Laravel puts in every session itself. */
    private const array OWN_KEYS = ['_token', '_previous', '_flash'];

    #[Override]
    protected function saveSession($request): void
    {
        $session = $request->session();
        $handler = $session->getHandler();
        // One already stored is always written: what it held may have just gone.
        if ($handler instanceof HashedSessionHandler && !$handler->isStored()
            && array_diff(array_keys($session->all()), self::OWN_KEYS) === []) {
            return;
        }

        parent::saveSession($request);
    }
}
