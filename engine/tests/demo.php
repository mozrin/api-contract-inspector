<?php

declare(strict_types=1);

use Inspector\ClientTest;
use Inspector\Inspector;

require __DIR__.'/../vendor/autoload.php';

function runAgainst(string $side, string $script): array
{
    $server = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:0', __DIR__.'/fixtures/server.php'],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        __DIR__.'/fixtures',
        ['INSPECTOR_FIXTURE' => $side],
    );
    if (!is_resource($server)) {
        throw new RuntimeException('Cannot start fixture.');
    }
    try {
        stream_set_timeout($pipes[2], 3);
        $ready = fgets($pipes[2]);
        if (!preg_match('~http://127\.0\.0\.1:[0-9]+~', $ready ?: '', $matches)) {
            throw new RuntimeException('Fixture did not start.');
        }
        $client = proc_open([PHP_BINARY, $script, $matches[0]], [1 => ['pipe', 'w']], $out);
        if (!is_resource($client)) {
            throw new RuntimeException('Cannot start client.');
        }
        $output = stream_get_contents($out[1]);
        fclose($out[1]);
        $status = proc_close($client);
        echo strtoupper($side)."\n".$output;
        return [$status, $output];
    } finally {
        proc_terminate($server);
        fclose($pipes[2]);
        proc_close($server);
    }
}

$report = (new Inspector())->compare(
    file_get_contents(__DIR__.'/fixtures/baseline.json'),
    file_get_contents(__DIR__.'/fixtures/candidate.json'),
);
$test = ClientTest::generate($report->findings()[0]);
if ($report->exitCode() !== 1 || !$test) {
    throw new RuntimeException('Expected a breaking change and generated client test.');
}
$file = tempnam(sys_get_temp_dir(), 'inspector-');
try {
    file_put_contents($file, $test);
    [$baselineStatus, $baseline] = runAgainst('baseline', $file);
    [$candidateStatus, $candidate] = runAgainst('candidate', $file);
    $error = json_decode(explode('FAIL: ', $candidate, 2)[1] ?? 'null');
    if ($baselineStatus !== 0 || !str_contains($baseline, 'received 201')
        || $candidateStatus !== 1 || !str_contains($candidate, 'received 400')
        || ($error->pointer ?? null) !== '/priority' || $error->keyword !== 'type' || $error->expected !== 'integer') {
        throw new RuntimeException('The observed behavior did not prove the priority regression.');
    }
    echo "Verified: the identical request passes the baseline and fails the candidate at /priority.\n";
} finally {
    unlink($file);
}
