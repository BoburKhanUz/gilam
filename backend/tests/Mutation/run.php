<?php

declare(strict_types=1);

/*
 * Mutation check for security-critical code (Phase 15, QF10).
 *
 *   php tests/Mutation/run.php [ID ...]
 *
 * For each mutant in mutants.php: apply it to the file, run its tests,
 * restore the file. A mutant is killed when its tests fail, or hang past
 * MUTATION_TIMEOUT seconds (default 300; the whole test process group is
 * stopped). Every test selection is first run unmutated and must pass, so
 * an environment problem is never counted as a kill. Exits non-zero on a
 * survivor or on a search text that no longer matches exactly once.
 *
 * The original of a mutated file is kept in .pending.json until it is
 * restored, so a run that was killed outright is repaired by the next one.
 */

$root = dirname(__DIR__, 2);
chdir($root);

$pending = __DIR__.'/.pending.json';
$timeout = (int) (getenv('MUTATION_TIMEOUT') ?: 300);

/** @var list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: list<string>}> $mutants */
$mutants = require __DIR__.'/mutants.php';
$only = array_slice($argv, 1);
if ($only !== []) {
    $mutants = array_values(array_filter($mutants, fn (array $m) => in_array($m[0], $only, true)));
}

$restore = function (bool $announce = false) use ($pending): void {
    if (! is_file($pending)) {
        return;
    }
    foreach (json_decode((string) file_get_contents($pending), true, flags: JSON_THROW_ON_ERROR) as $file => $contents) {
        if (file_put_contents($file, $contents) === false) {
            fwrite(STDERR, "Cannot restore $file from $pending.\n");
            exit(2);
        }
        if ($announce) {
            printf("restored %s (left mutated by an interrupted run)\n", $file);
        }
    }
    unlink($pending);
};

$restore(true); // an earlier run that was killed before restoring

$child = null;
pcntl_async_signals(true);
foreach ([SIGINT, SIGTERM] as $signal) {
    pcntl_signal($signal, function () use (&$child, $restore): void {
        if ($child !== null) {
            posix_kill(-$child, SIGKILL);
        }
        $restore();
        exit(130);
    });
}

/** @return array{0: string, 1: string} [killed|passed|timeout, summary] */
$runTests = function (array $tests) use (&$child, $timeout): array {
    // Own process group, so a hang can be stopped with every process it started.
    $command = array_merge(['setsid', PHP_BINARY, 'artisan', 'test', '--stop-on-failure'], $tests);
    $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
    $child = proc_get_status($process)['pid'];
    stream_set_blocking($pipes[1], false);
    $output = '';
    $deadline = time() + $timeout;
    $timedOut = false;

    while (! feof($pipes[1])) {
        if (time() >= $deadline) {
            posix_kill(-$child, SIGKILL);
            $timedOut = true;

            break;
        }
        $read = [$pipes[1]];
        $write = $except = null;
        if (stream_select($read, $write, $except, 1) > 0) {
            $output .= (string) fread($pipes[1], 65536);
        }
    }
    fclose($pipes[1]);
    $status = proc_close($process);
    $child = null;

    if ($timedOut) {
        return ['timeout', "no result after {$timeout}s"];
    }
    preg_match_all('/Tests:\s+(.+)/', $output, $summary);
    $last = trim((string) (end($summary[1]) ?: array_slice(explode("\n", trim($output)), -1)[0]));

    return [$status === 0 ? 'passed' : 'killed', preg_replace('/\e\[[0-9;]*m/', '', $last)];
};

$failures = [];
$baselines = [];
foreach ($mutants as [$id, $what, $file, $search, $replace, $tests]) {
    $selection = implode(' ', $tests);
    if (! isset($baselines[$selection])) {
        [$result, $summary] = $runTests($tests);
        printf("baseline %s :: %s\n", $selection, $summary);
        if ($result !== 'passed') {
            fwrite(STDERR, "The unmutated tests do not pass; fix them first.\n");
            exit(2);
        }
        $baselines[$selection] = true;
    }

    $contents = (string) file_get_contents($file);
    $matches = substr_count($contents, $search);
    if ($matches !== 1) {
        printf("STALE    %-5s %s :: search text found %d times in %s\n", $id, $what, $matches, $file);
        $failures[] = "$id (stale)";

        continue;
    }

    file_put_contents($pending, json_encode([$file => $contents], JSON_THROW_ON_ERROR));
    if (file_put_contents($file, str_replace($search, $replace, $contents)) === false) {
        unlink($pending);
        fwrite(STDERR, "Cannot write $file; run as the owner of the files.\n");
        exit(2);
    }
    try {
        [$result, $summary] = $runTests($tests);
    } finally {
        $restore();
    }

    printf("%s %-5s %s :: %s\n", match ($result) {
        'killed' => 'KILLED  ',
        'timeout' => 'KILLED  ',
        default => 'SURVIVED',
    }, $id, $what, ($result === 'timeout' ? 'hang — ' : '').$summary);
    if ($result === 'passed') {
        $failures[] = $id;
    }
}

printf("\n%d / %d mutants killed\n", count($mutants) - count($failures), count($mutants));
if ($failures !== []) {
    printf("Not killed: %s\n", implode(', ', $failures));
    exit(1);
}
