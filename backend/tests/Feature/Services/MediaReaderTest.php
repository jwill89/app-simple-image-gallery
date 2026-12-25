<?php

declare(strict_types=1);

use App\Exceptions\MediaReaderException;
use App\Jobs\ProcessNewMedia;
use App\Jobs\RebuildFromFile;
use App\Services\Media\LocalMediaReader;
use App\Services\Media\MediaDerivative;
use App\Services\Media\MediaMetadata;
use App\Services\Media\MediaReader;
use App\Services\Media\MediaReaderServer;
use App\Services\Media\MediaReading;
use App\Services\Media\SocketMediaReader;
use App\Services\Media\Thumbnailer;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\Support\ContractFixture;
use Tests\Support\ReaderService;

// The media reader: in production the app has every media file read by a service
// with an account of its own, over a socket. ReaderService stands in for that
// service, or answers with what a test gives it.

/** A WebP of this size, as ffmpeg would make one. */
function webp(int $width, int $height): string
{
    ob_start();
    imagewebp(imagecreatetruecolor(max(1, $width), max(1, $height)));

    return (string) ob_get_clean();
}

/**
 * What a reader answers, a line of JSON and then the thumbnails, with $changes
 * made to a good one.
 *
 * @param array<string, mixed> $changes
 */
function answered(array $changes = [], string $thumbnails = ''): string
{
    return MediaReaderServer::GREETING
        . json_encode([...['fingerprint' => null, 'problem' => '', 'width' => 40, 'height' => 56, 'duration' => 0, 'thumbnails' => []], ...$changes])
        . "\n" . $thumbnails;
}

/**
 * What the app sends a reader: a line of JSON, with $changes made to a good
 * one, and then the file.
 *
 * @param array<string, mixed> $changes
 */
function asked(array $changes = []): string
{
    $file = File::get(ContractFixture::path('uploads/tiny.png'));

    return json_encode([...['type' => 'image', 'extension' => 'png', 'size' => strlen($file), 'wanted' => ['thumbnails', 'metadata']], ...$changes], JSON_THROW_ON_ERROR) . "\n{$file}";
}

/** What the server's end answers to $request. */
function served(string $request): string
{
    $in = fopen('php://memory', 'w+b');
    $out = fopen('php://memory', 'w+b');
    if ($in === false || $out === false) {
        throw new RuntimeException('No memory stream.');
    }
    fwrite($in, $request);
    rewind($in);
    new MediaReaderServer(app(LocalMediaReader::class))->serve($in, $out);
    rewind($out);

    return (string) stream_get_contents($out);
}

/** What $name is set to in one of the deploy's unit files. */
function unitSetting(string $unit, string $name): string
{
    preg_match("/^{$name}=(.*)$/m", File::get(base_path("../deploy/{$unit}")), $matches);

    return $matches[1] ?? '';
}

afterEach(function (): void {
    ReaderService::stopAll();
});

test('only production has its files read by the service', function (): void {
    expect(app(MediaReader::class))->toBeInstanceOf(LocalMediaReader::class);

    app()->detectEnvironment(static fn(): string => 'production');

    expect(app(MediaReader::class))->toBeInstanceOf(SocketMediaReader::class);
});

test('the service reads a file as the app itself does', function (string $file, string $type): void {
    $path = ContractFixture::path("uploads/{$file}");
    $wanted = [MediaDerivative::Fingerprints, MediaDerivative::Metadata];

    $reading = new SocketMediaReader(ReaderService::run())->read($path, $type, ...$wanted);

    expect($reading)->toEqual(app(LocalMediaReader::class)->read($path, $type, ...$wanted))
        ->and($reading->metadata['width'])->toBeGreaterThan(0)
        ->and($reading->thumbnails)->toBe([]);
})->with([
    'an image' => ['tiny.png', 'image'],
    'an animated GIF' => ['animated.gif', 'video'],
]);

test('the service takes a file larger than any buffer, whole', function (): void {
    $path = sys_get_temp_dir() . '/gallery-reader-' . bin2hex(random_bytes(4)) . '.png';
    // PHP reads an image's size from its start and ignores what follows it.
    File::put($path, File::get(ContractFixture::path('uploads/tiny.png')) . random_bytes(5_000_000));

    try {
        $reading = new SocketMediaReader(ReaderService::run())->read($path, 'image', MediaDerivative::Metadata);
    } finally {
        File::delete($path);
    }

    expect($reading->metadata)->toBe(['width' => 40, 'height' => 56, 'duration' => 0.0]);
});

test('an image that can\'t be read has no fingerprint, and the reader says why', function (): void {
    $reading = new SocketMediaReader(ReaderService::run())->read(ContractFixture::path('uploads/not-an-image.png'), 'image', ...MediaDerivative::cases());

    expect($reading->fingerprint)->toBeNull()
        ->and($reading->problem)->not->toBe('')
        ->and($reading->metadata)->toBe(['width' => 0, 'height' => 0, 'duration' => 0.0])
        ->and($reading->thumbnails)->toBe(['', '']);
});

test('the server hands over the thumbnails with the reading, and keeps no copy of the file', function (): void {
    $made = [webp(143, 200), webp(286, 400)];
    $source = '';
    Process::fake(static function (PendingProcess $process) use ($made, &$source): ProcessResult {
        $command = (array) $process->command;
        $source = (string) $command[2];
        File::put((string) end($command), $made[str_contains((string) $command[4], '400') ? 1 : 0]);

        return Process::result();
    });

    $reading = new SocketMediaReader(ReaderService::answering(served(asked())))
        ->read(ContractFixture::path('uploads/tiny.png'), 'image', MediaDerivative::Thumbnails, MediaDerivative::Metadata);

    expect($reading)->toEqual(new MediaReading(metadata: ['width' => 40, 'height' => 56, 'duration' => 0.0], thumbnails: $made))
        ->and($source)->toEndWith('.png')
        ->and(is_file($source))->toBeFalse();
});

test('the script the service runs reads a file without the app\'s settings', function (): void {
    // An empty APP_KEY and a database that isn't there would stop the app from starting.
    $script = new SymfonyProcess([PHP_BINARY, base_path('media-reader')], sys_get_temp_dir(), ['APP_KEY' => '', 'DB_DATABASE' => '/nowhere/gallery.db'], asked(['wanted' => ['fingerprints', 'metadata']]));
    $script->mustRun();

    $reading = new SocketMediaReader(ReaderService::answering($script->getOutput()))
        ->read(ContractFixture::path('uploads/tiny.png'), 'image', MediaDerivative::Fingerprints, MediaDerivative::Metadata);

    expect($reading->fingerprint)->toBe('1101111110010111011110010111100101111101011101110110011101110111')
        ->and($reading->metadata)->toBe(['width' => 40, 'height' => 56, 'duration' => 0.0]);
});

test('the server refuses a request that doesn\'t say what to read, or a file cut short', function (array $changes): void {
    expect(static fn(): string => served(asked($changes)))->toThrow(MediaReaderException::class);
})->with([
    'no type' => [['type' => null]],
    'a path for an extension' => [['extension' => '../../x']],
    'more of the file than came' => [['size' => 10_000]],
]);

test('an answer that isn\'t what a reader gives is refused', function (string $answer): void {
    $read = static fn(): MediaReading => new SocketMediaReader(ReaderService::answering($answer), patience: 0)
        ->read(ContractFixture::path('uploads/tiny.png'), 'image', MediaDerivative::Metadata);

    expect($read)->toThrow(MediaReaderException::class);
})->with([
    'no greeting' => fn(): string => 'hello',
    'nothing after the greeting' => fn(): string => MediaReaderServer::GREETING,
    'not JSON' => fn(): string => MediaReaderServer::GREETING . "<html>\n",
    'a fingerprint that isn\'t one' => fn(): string => answered(['fingerprint' => str_repeat('2', 64)]),
    'a size in words' => fn(): string => answered(['height' => '56']),
    'one thumbnail' => fn(): string => answered(['thumbnails' => [strlen(webp(9, 9))]], webp(9, 9)),
    'a thumbnail cut short' => fn(): string => answered(['thumbnails' => [strlen(webp(9, 9)) + 5, 0]], webp(9, 9)),
    'a thumbnail too large to be one' => fn(): string => answered(['thumbnails' => [strlen(webp(201, 9)), 0]], webp(201, 9)),
    'a page in place of a thumbnail' => fn(): string => answered(['thumbnails' => [6, 0]], '<html>'),
    'a length no thumbnail has' => fn(): string => answered(['thumbnails' => [2_000_000, 0]], str_repeat('x', 2_000_000)),
]);

test('a size or a duration no file has, which a corrupt one can claim, is taken as not known', function (): void {
    $reading = new SocketMediaReader(ReaderService::answering(answered(['width' => -1, 'height' => 56, 'duration' => 1e12, 'thumbnails' => []])))
        ->read(ContractFixture::path('uploads/tiny.png'), 'image', MediaDerivative::Metadata);

    expect($reading->metadata)->toBe(['width' => 0, 'height' => 56, 'duration' => 0.0]);
});

test('a reader that never answers is given up on', function (): void {
    expect(static fn() => new SocketMediaReader('tcp://127.0.0.1:1', patience: 0)->read(ContractFixture::path('uploads/tiny.png'), 'image'))
        ->toThrow(MediaReaderException::class, 'The media reader isn\'t answering.');
});

test('a file that is gone isn\'t sent', function (): void {
    expect(static fn() => new SocketMediaReader('tcp://127.0.0.1:1', patience: 0)->read('/nowhere/tiny.png', 'image'))
        ->toThrow(MediaReaderException::class, 'can\'t be opened');
});

test('in production the app asks the service its units set up', function (): void {
    app()->detectEnvironment(static fn(): string => 'production');
    $reader = app(MediaReader::class);

    expect($reader)->toBeInstanceOf(SocketMediaReader::class)
        ->and(new ReflectionProperty(SocketMediaReader::class, 'address')->getValue($reader))->toBe('unix://' . unitSetting('gallery-media.socket', 'ListenStream'))
        ->and(unitSetting('gallery-media@.service', 'ExecStart'))->toEndWith(' __WEB_ROOT__/media-reader');
});

/**
 * The seconds a class of the reader's gives its work.
 *
 * @param class-string $class
 */
function timeLimit(string $class): int
{
    $limit = new ReflectionClassConstant($class, 'TIME_LIMIT')->getValue();

    return is_int($limit) ? $limit : 0;
}

/** @param class-string $job */
function jobTimeout(string $job): int
{
    return new ReflectionClass($job)->getAttributes(Timeout::class)[0]->newInstance()->timeout;
}

test('each time limit outlasts the ones inside it', function (): void {
    $patience = new ReflectionParameter([SocketMediaReader::class, '__construct'], 'patience')->getDefaultValue();

    // One look by ffprobe, and two tries by ffmpeg at each thumbnail.
    expect((int) unitSetting('gallery-media@.service', 'RuntimeMaxSec'))->toBeGreaterThan(timeLimit(MediaMetadata::class) + 2 * count(Thumbnailer::SIZES) * timeLimit(Thumbnailer::class))
        ->toBeLessThan(timeLimit(SocketMediaReader::class))
        ->and(min(jobTimeout(ProcessNewMedia::class), jobTimeout(RebuildFromFile::class)))->toBeGreaterThan(timeLimit(SocketMediaReader::class) + $patience)
        ->and(max(jobTimeout(ProcessNewMedia::class), jobTimeout(RebuildFromFile::class)))->toBeLessThan(config()->integer('queue.connections.database.retry_after'));
});
