<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Rows of a many-to-many table. */
final class Links
{
    /**
     * Links the relation's record to these ids, and leaves the links it has. In one
     * statement, which two requests adding the same link at once can both run: Laravel's
     * syncWithoutDetaching() reads the links before it adds any, and the second fails.
     *
     * @template TRelated of Model
     * @template TParent of Model
     *
     * @param BelongsToMany<TRelated, TParent> $relation
     * @param list<int> $ids
     * @return int how many it didn't have
     */
    public static function add(BelongsToMany $relation, array $ids): int
    {
        return $relation->newPivotStatement()->insertOrIgnore(array_map(static fn(int $id): array => [
            $relation->getForeignPivotKeyName() => $relation->getParent()->getKey(),
            $relation->getRelatedPivotKeyName() => $id,
        ], $ids));
    }
}
