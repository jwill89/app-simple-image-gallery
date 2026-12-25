<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * A stand-in for the media reader service, in a process of its own
 * (reader-service.php), listening on this machine alone. A test that starts one
 * calls stopAll() at its end.
 */
final class ReaderService
{
    /** @var list<Process> */
    private static array $running = [];

    /** Start one that reads files as the service does. Its address is returned. */
    public static function run(): string
    {
        return self::start('');
    }

    /** Start one that answers every connection with $bytes, whatever it is sent. */
    public static function answering(string $bytes): string
    {
        return self::start($bytes);
    }

    public static function stopAll(): void
    {
        foreach (self::$running as $process) {
            $process->stop(0);
        }
        self::$running = [];
    }

    private static function start(string $answer): string
    {
        $process = new Process([PHP_BINARY, __DIR__ . '/reader-service.php'], input: $answer, timeout: 60);
        self::$running[] = $process;
        $address = '';
        $process->start();
        $process->waitUntil(static function (string $type, string $output) use (&$address): bool {
            $address .= $type === Process::OUT ? $output : '';

            return str_ends_with($address, "\n");
        });

        return $address !== '' ? trim($address) : throw new RuntimeException("The stand-in media reader didn't start: {$process->getErrorOutput()}");
    }
}
