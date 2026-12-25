<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 * Two of Apache's rules, read as text and tried as patterns: which request may carry more
 * than 1 MB, and which files in the media folder are never run. Apache isn't started here.
 */

test('only an upload may carry more than 1 MB', function (): void {
    $rule = '~RewriteCond %\{THE_REQUEST\} !(\S+\\\\ \S+\\\\ \])\n\s*RewriteCond expr "%\{HTTP:Content-Length\} -gt (\d+) \|\|~';
    preg_match($rule, (string) file_get_contents(public_path('.htaccess')), $found);
    $upload = $found[1] ?? '';

    $exempt = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        foreach ($route->methods() as $method) {
            if (preg_match("~{$upload}~", "{$method} /{$route->uri()} HTTP/2.0") === 1) {
                $exempt[] = "{$method} /{$route->uri()}";
            }
        }
    }

    expect($exempt)->toBe(['POST /api/media'])
        ->and((int) ($found[2] ?? 0))->toBe(1024 * 1024);
});

test('nothing PHP runs is served from the media folder', function (): void {
    $vhost = (string) file_get_contents(base_path('../deploy/apache-vhost.conf'));
    $rule = '~<Directory "__WEB_ROOT__/public/media">.*?<FilesMatch "(.+?)">\s+Require all denied~s';
    preg_match($rule, $vhost, $found);
    $refuses = $found[1] ?? '';

    foreach (['a.php' => 1, 'a.phtml' => 1, 'a.phar' => 1, 'a.png.php' => 1, 'a.png' => 0, 'a.mp4' => 0, 'a.php.png' => 0] as $file => $refused) {
        expect(preg_match("~{$refuses}~", $file))->toBe($refused, $file);
    }
});
