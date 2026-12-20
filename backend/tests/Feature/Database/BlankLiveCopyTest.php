<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;

// scripts/blank-live-copy.sql, which clears the secrets from a copy of the live
// database before it leaves the host. Each table of a migrated database gets a row
// with a value of its own in every text column, the file runs as the host runs it,
// and what is left is read back.

/** A column whose name says it may hold a secret, or an address something is sent to. */
const LOOKS_SECRET = '/token|secret|hash|password|passkey|credential|challenge|webhook|session|payload|email|(^|_)(key|code|pem|url)s?(_|$)/';

/** The columns with such a name that the copy keeps, and why. */
const KEPT_IN_THE_COPY = [
    'media.hash' => 'the MD5 of the picture\'s file, shown on its page to every visitor',
];

/** @return list<array<string, mixed>> */
function copyRows(PDO $db, string $sql): array
{
    $result = $db->query($sql);

    return $result === false ? [] : array_values($result->fetchAll(PDO::FETCH_ASSOC));
}

/** @return list<string> The tables, but for Laravel's migration log and SQLite's own. */
function copyTables(PDO $db): array
{
    return array_map(
        static fn(array $row): string => (string) $row['name'],
        copyRows($db, "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\' AND name <> 'migrations' ORDER BY name"),
    );
}

/** What a column of the row added to each table holds: a marker of its own where it takes text, 1 for a number or a key. */
function copyValue(string $table, string $column, string $type): int|string
{
    return match (true) {
        preg_match('/int|float/i', $type) === 1 => 1,
        strcasecmp($type, 'datetime') === 0 => '2026-01-01T00:00:00Z',
        default => "marker {$table}.{$column}",
    };
}

/** A database with the migrated schema and one row in each table. */
function filledCopy(): PDO
{
    $db = new PDO('sqlite::memory:');
    foreach (DB::table('sqlite_master')->whereNotNull('sql')->where('name', 'not like', 'sqlite_%')->orderByDesc('type')->pluck('sql') as $statement) {
        $db->exec((string) $statement);
    }
    foreach (copyTables($db) as $table) {
        $row = [];
        foreach (copyRows($db, "PRAGMA table_info(\"{$table}\")") as $column) {
            $row[(string) $column['name']] = copyValue($table, (string) $column['name'], (string) $column['type']);
        }
        $db->prepare(sprintf('INSERT INTO "%s" ("%s") VALUES (%s)', $table, implode('", "', array_keys($row)), implode(', ', array_fill(0, count($row), '?'))))
            ->execute(array_values($row));
    }

    return $db;
}

/** Run the file's statements in one transaction with foreign keys off, as the host does. */
function blankCopy(PDO $db): void
{
    $db->exec('PRAGMA foreign_keys = OFF; BEGIN; ' . file_get_contents(base_path('../scripts/blank-live-copy.sql')) . "\n; COMMIT;");
}

/** @return list<string> The columns that still hold their marker, as table.column. */
function markedColumns(PDO $db): array
{
    $marked = [];
    foreach (copyTables($db) as $table) {
        foreach (copyRows($db, "PRAGMA table_info(\"{$table}\")") as ['name' => $column]) {
            $column = (string) $column;
            if (copyRows($db, "SELECT 1 FROM \"{$table}\" WHERE \"{$column}\" = 'marker {$table}.{$column}'") !== []) {
                $marked[] = "{$table}.{$column}";
            }
        }
    }
    sort($marked);

    return $marked;
}

test('what signs someone in or would call Danbooru is cleared, and nothing else', function (): void {
    $db = filledCopy();
    $before = markedColumns($db);

    blankCopy($db);

    expect(array_values(array_diff($before, markedColumns($db))))->toBe([
        'failed_jobs.connection',
        'failed_jobs.exception',
        'failed_jobs.payload',
        'failed_jobs.queue',
        'failed_jobs.uuid',
        'job_batches.failed_job_ids',
        'job_batches.id',
        'job_batches.name',
        'job_batches.options',
        'jobs.payload',
        'jobs.queue',
        'passkeys.credential',
        'passkeys.credential_id',
        'passkeys.name',
        'sessions.id',
        'sessions.ip_address',
        'sessions.payload',
        'sessions.user_agent',
        'users.password',
        'users.remember_token',
    ])
        ->and(copyRows($db, 'SELECT username, password, remember_token FROM users'))->toBe([['username' => 'marker users.username', 'password' => '', 'remember_token' => null]])
        ->and(copyRows($db, 'PRAGMA foreign_key_check'))->toBe([]);
});

test('no column that looks like a secret is left', function (): void {
    $db = filledCopy();

    blankCopy($db);

    $left = array_filter(markedColumns($db), static fn(string $column): bool => preg_match(LOOKS_SECRET, explode('.', $column)[1]) === 1);
    expect(array_values($left))->toBe(
        array_keys(KEPT_IN_THE_COPY),
        'Clear the column in scripts/blank-live-copy.sql, or add it to KEPT_IN_THE_COPY with the reason the copy may hold it.',
    );
});

test('no password signs in to an account of the copy', function (): void {
    User::factory()->create(['username' => 'reader', 'password' => 'long-enough']);
    DB::table('users')->update(['password' => '', 'remember_token' => null]);

    foreach (['', 'long-enough'] as $password) {
        expect(fromGallery()->postJson('/api/auth/login', ['username' => 'reader', 'password' => $password])->baseResponse->getStatusCode())->toBeGreaterThanOrEqual(400);
    }
});
