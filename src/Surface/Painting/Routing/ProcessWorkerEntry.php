<?php

declare(strict_types=1);

/*
 * The painting worker process. Its one argument is the application's autoloader. Messages arrive on
 * STDIN and replies leave on descriptor 3, both as Voyager's process frames; STDOUT and STDERR are the
 * parent's own, so nothing printed here can be read as a reply. Every message is answered.
 */

use Voyager\IOPools\WorkerPools\Process\Frame;
use Surface\Painting\Routing\PaintingWorkerHost;

require $argv[1];

$replies = fopen('php://fd/3', 'w');

$answer = function (array $reply) use ($replies): void {
    $frame = Frame::encode($reply);
    $written = 0;
    $total = strlen($frame);

    while ($written < $total) {
        $n = fwrite($replies, substr($frame, $written));

        if ($n === false || $n === 0) {
            exit(1);
        }

        $written += $n;
    }

    fflush($replies);
};

/** @var PaintingWorkerHost|null $host */
$host = null;
$boot_error = 'The worker was sent a message before it booted.';
$inbox = '';

while (true) {
    $chunk = fread(STDIN, 65536);

    if ($chunk === false || ($chunk === '' && feof(STDIN))) {
        break;
    }

    $inbox .= $chunk;

    while (!is_null($message = Frame::take($inbox))) {
        $cmd = $message['cmd'] ?? '';

        if ($cmd === 'boot') {
            try {
                $host = PaintingWorkerHost::boot($argv[1], $message['bridge_class'], $message['config'] ?? [], $message['fonts'] ?? [], $message['text_bridge_class'] ?? null);
                $answer(['ok' => true, 'seq' => $message['seq'] ?? 0]);
            } catch (Throwable $e) {
                $boot_error = $e::class.': '.$e->getMessage();
                $answer(['ok' => false, 'error' => $boot_error, 'seq' => $message['seq'] ?? 0]);
            }

            continue;
        }

        $answer(is_null($host)
            ? ['ok' => false, 'error' => $boot_error, 'seq' => $message['seq'] ?? 0]
            : $host->handle($message));

        if ($cmd === 'shutdown') {
            exit(0);
        }
    }
}
