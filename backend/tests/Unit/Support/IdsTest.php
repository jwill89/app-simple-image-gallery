<?php

declare(strict_types=1);

use App\Support\Ids;

// Ids out of a JSON body: whole numbers, and nothing a cast would make one.

it('reads a whole number, or its digits', function (mixed $value, int $id): void {
    expect(Ids::one($value))->toBe($id);
})->with([[5, 5], ['5', 5], [5.0, 5], [0, 0], [-3, -3], [PHP_INT_MAX, PHP_INT_MAX]]);

it('reads nothing else', function (mixed $value): void {
    expect(Ids::one($value))->toBeNull();
})->with([
    'text' => 'x',
    'nothing' => null,
    'true' => true,
    'a fraction' => 5.5,
    'a list' => [[1]],
    // How json_decode() gives a whole number past PHP's range.
    'a number too large' => 9223372036854775808,
    'its digits' => '9223372036854775808',
]);

it('reads a list of whole numbers whole, or not at all', function (): void {
    expect(Ids::list([3, '5', -1]))->toBe([3, 5, -1])
        ->and(Ids::list([]))->toBe([])
        ->and(Ids::list([3, 'x']))->toBeNull()
        ->and(Ids::list(['first' => 3]))->toBeNull()
        ->and(Ids::list(3))->toBeNull()
        ->and(Ids::list(null))->toBeNull();
});
