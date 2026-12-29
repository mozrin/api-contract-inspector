<?php

declare(strict_types=1);

it('exposes the documented exit codes and deterministic JSON on stdout', function (string $case, int $expected) {
    $base = __DIR__.'/fixtures/baseline.json';
    $candidate = json_decode(file_get_contents(__DIR__.'/fixtures/candidate.json'));
    if ($case === 'description only') {
        $schema = $candidate->paths->{'/orders'}->post->requestBody->content->{'application/json'}->schema;
        $schema->properties->priority = (object) ['description' => 'Optional priority'];
    }
    $file = tempnam(sys_get_temp_dir(), 'contract-');
    try {
        $input = match ($case) {
            'identical' => file_get_contents($base),
            'breaking', 'description only' => json_encode($candidate),
            'unknown' => json_encode(array_replace((array) $candidate, ['openapi' => '3.0.3'])),
            'invalid' => '{',
        };
        file_put_contents($file, $input);
        $arguments = array_map('escapeshellarg', [PHP_BINARY, __DIR__.'/../bin/inspect', $base, $file]);
        exec(implode(' ', $arguments).' 2>/dev/null', $output, $status);
        expect($status)->toBe($expected);
        if ($expected === 3) {
            expect($output)->toBeEmpty();
        } else {
            $report = json_decode(implode("\n", $output), true, 64, JSON_THROW_ON_ERROR);
            expect($report['verdict'])->toBe(['compatible', 'breaking', 'inconclusive'][$expected]);
        }
    } finally {
        unlink($file);
    }
})->with([
    ['identical', 0],
    ['description only', 0],
    ['breaking', 1],
    ['unknown', 2],
    ['invalid', 3],
]);
