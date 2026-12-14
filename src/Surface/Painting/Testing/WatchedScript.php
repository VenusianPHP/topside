<?php

namespace Surface\Painting\Testing;

/**
 * Runs a PHP script in a child process under a deadline, so a test of something that could hang
 * fails on its own instead of holding the suite. The script reports by printing one line that starts
 * with "RESULT " followed by JSON; anything else it prints is kept as its output.
 */
final class WatchedScript
{
    /**
     * @param list<string> $arguments
     * @return array{result: array<string, mixed>|null, timed_out: bool, exit: int, output: string}
     */
    public static function run(string $script, array $arguments = [], float $deadline = 15.0): array
    {
        $process = proc_open(
            [PHP_BINARY, '-d', 'memory_limit=512M', $script, ...$arguments],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $output = '';
        $timed_out = false;
        $exit = -1;
        $ends_at = microtime(true) + $deadline;

        // A worker the script starts can inherit its output, so the script's own exit ends the
        // wait, not the end of its pipes.
        while (true) {
            $read = [$pipes[1], $pipes[2]];
            $write = null;
            $except = null;

            if (stream_select($read, $write, $except, 0, 100_000) > 0) {
                foreach ($read as $pipe) {
                    $output .= (string) fread($pipe, 65536);
                }
            }

            $status = proc_get_status($process);

            if (!$status['running']) {
                $exit = $status['exitcode'];
                break;
            }

            if (microtime(true) >= $ends_at) {
                $timed_out = true;
                proc_terminate($process, 9);
                break;
            }
        }

        $output .= (string) fread($pipes[1], 1 << 20).(string) fread($pipes[2], 1 << 20);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $result = null;

        foreach (explode("\n", $output) as $line) {
            if (str_starts_with($line, 'RESULT ')) {
                $result = json_decode(substr($line, 7), true);
            }
        }

        return ['result' => $result, 'timed_out' => $timed_out, 'exit' => $exit, 'output' => $output];
    }

    /**
     * Prints a script's report in the form run() reads.
     *
     * @param array<string, mixed> $result
     */
    public static function report(array $result): void
    {
        fwrite(STDOUT, "\nRESULT ".json_encode($result)."\n");
    }
}
