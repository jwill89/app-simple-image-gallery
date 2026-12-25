<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector;

// The shared Rector set (no dead code), current PHP idioms for the PHP composer.json
// requires, and rector-laravel's rules for the installed Laravel version. `composer
// rector` applies, `composer rector:check` (the CI step) lists.
return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/app',
        __DIR__ . '/bootstrap/app.php',
        __DIR__ . '/config',
        __DIR__ . '/database',
        __DIR__ . '/media-reader',
        __DIR__ . '/public/index.php',
        __DIR__ . '/routes',
        __DIR__ . '/tests',
    ])
    ->withSets([__DIR__ . '/../shared/lint/php/rector-set.php'])
    ->withPhpSets(php86: true)
    ->withComposerBased(laravel: true)
    ->withSkip([
        // The baseline's down() is empty on purpose, and its comment says why: rolling it
        // back must not touch tables it may not have created.
        RemoveEmptyClassMethodRector::class => [
            __DIR__ . '/database/migrations/0001_01_01_000000_create_gallery_tables.php',
        ],
    ]);
