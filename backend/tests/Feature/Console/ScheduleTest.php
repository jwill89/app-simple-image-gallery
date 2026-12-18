<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

// routes/console.php: the nightly ingest, and the cache's sweep. Expired sessions
// need no schedule: requests sweep them as they arrive (session.lottery).

/** @return array<string, Event> */
function scheduled(): array
{
    $events = [];
    foreach (app(Schedule::class)->events() as $event) {
        $events[(string) preg_replace('/^.*artisan[\'"]? /', '', (string) $event->command)] = $event;
    }

    return $events;
}

test('the ingest runs at midnight, never two at once', function (): void {
    $ingest = scheduled()['gallery:ingest'] ?? null;

    expect($ingest)->not->toBeNull()
        ->and($ingest?->expression)->toBe('0 0 * * *')
        ->and($ingest?->withoutOverlapping)->toBeTrue();
});

test('expired cache entries are swept every ten minutes', function (): void {
    $sweep = scheduled()['gallery:sweep-cache'] ?? null;

    expect($sweep)->not->toBeNull()
        ->and($sweep?->expression)->toBe('*/10 * * * *')
        ->and($sweep?->withoutOverlapping)->toBeTrue();
});

test('nothing else is scheduled', function (): void {
    expect(array_keys(scheduled()))->toBe(['gallery:ingest', 'gallery:sweep-cache']);
});
