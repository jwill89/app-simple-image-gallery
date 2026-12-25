<?php

declare(strict_types=1);

use App\Services\Media\MediaReader;
use App\Services\Media\MediaReaderServer;
use App\Services\Media\SocketMediaReader;
use Tests\Support\ReaderService;

// gallery:check-reader, which the deploy runs to see that the media reader
// service answers and has its tools.

/**
 * Has the app ask a reader that gives this answer.
 *
 * @param array<string, mixed> $answer
 */
function readerAnswers(array $answer, string $thumbnails = ''): void
{
    $address = ReaderService::answering(MediaReaderServer::GREETING . json_encode(['problem' => '', 'width' => 16, 'height' => 16, ...$answer]) . "\n{$thumbnails}");
    app()->instance(MediaReader::class, new SocketMediaReader($address, patience: 0));
}

afterEach(function (): void {
    ReaderService::stopAll();
});

test('it passes when each tool gave its part', function (): void {
    ob_start();
    imagewebp(imagecreatetruecolor(16, 16));
    $thumbnail = (string) ob_get_clean();
    readerAnswers(['fingerprint' => str_repeat('01', 32), 'duration' => 1.0, 'thumbnails' => [strlen($thumbnail), strlen($thumbnail)]], $thumbnail . $thumbnail);

    command('gallery:check-reader')->expectsOutput('The media reader answers, and GD, ffprobe and ffmpeg work in it.')->assertSuccessful();
});

test('it names the tools that don\'t work', function (): void {
    readerAnswers(['fingerprint' => str_repeat('01', 32), 'duration' => 0, 'thumbnails' => [0, 0]]);

    command('gallery:check-reader')
        ->expectsOutput('The media reader answers, but not all of its tools work: ffprobe (no duration), ffmpeg (no thumbnails).')
        ->assertFailed();
});

test('its sample has a fingerprint, which GD alone gives', function (): void {
    // The stand-in runs the real tools, of which only GD is sure to be here.
    app()->instance(MediaReader::class, new SocketMediaReader(ReaderService::run()));

    command('gallery:check-reader')->doesntExpectOutputToContain('no fingerprint');
});

test('it fails when the service isn\'t up, and where there is none', function (): void {
    command('gallery:check-reader')->expectsOutputToContain('There is no media reader service here')->assertFailed();

    app()->instance(MediaReader::class, new SocketMediaReader('tcp://127.0.0.1:1', patience: 0));
    command('gallery:check-reader')->expectsOutputToContain('The media reader isn\'t answering.')->assertFailed();
});
