<?php

declare(strict_types=1);

/**
 * The process behind Tests\Support\ReaderService: prints the address it listens
 * on, then serves connections until it is stopped. Given an answer on standard
 * input, it sends that to each; given nothing, it reads their files.
 */

use App\Services\Fingerprinter;
use App\Services\Media\LocalMediaReader;
use App\Services\Media\MediaMetadata;
use App\Services\Media\MediaReaderServer;
use App\Services\Media\Thumbnailer;
use Illuminate\Process\Factory;

$answer = (string) stream_get_contents(STDIN);
$listener = stream_socket_server('tcp://127.0.0.1:0');
if ($listener === false) {
    exit(1);
}
echo 'tcp://', stream_socket_get_name($listener, false), "\n";

$server = null;
if ($answer === '') {
    require dirname(__DIR__, 2) . '/vendor/autoload.php';
    $processes = new Factory();
    $server = new MediaReaderServer(new LocalMediaReader(new Fingerprinter(), new MediaMetadata($processes), new Thumbnailer($processes)));
}
while (($connection = stream_socket_accept($listener, -1)) !== false) {
    if ($server !== null) {
        $server->serve($connection, $connection);
    } else {
        fwrite($connection, $answer);
        stream_socket_shutdown($connection, STREAM_SHUT_WR);
        // Closed with something unread, the connection would drop the answer too.
        stream_get_contents($connection);
    }
    fclose($connection);
}
