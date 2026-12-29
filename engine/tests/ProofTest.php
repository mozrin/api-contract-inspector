<?php

declare(strict_types=1);

use Inspector\ClientTest;
use Inspector\Inspector;
use Opis\JsonSchema\Validator;

it('validates the counterexample and positive controls on both contracts', function (string $payload, bool $candidateValid) {
    $validator = new Validator();
    foreach (['baseline', 'candidate'] as $side) {
        $fixture = json_decode(file_get_contents(__DIR__."/fixtures/$side.json"));
        $schema = $fixture->paths->{'/orders'}->post->requestBody->content->{'application/json'}->schema;
        $result = $validator->validate(json_decode($payload), $schema);
        expect($result->isValid())->toBe($side === 'baseline' || $candidateValid);
    }
})->with([
    'existing string' => ['{"priority":"high"}', false],
    'omitted' => ['{}', true],
    'integer' => ['{"priority":2}', true],
    'unrelated field' => ['{"other":"high"}', true],
]);

it('only generates a client test for the supported finding', function () {
    $report = (new Inspector())->compare(
        file_get_contents(__DIR__.'/fixtures/baseline.json'),
        file_get_contents(__DIR__.'/fixtures/candidate.json'),
    );
    $finding = $report->findings()[0];
    expect(ClientTest::generate($finding))->toContain('{"priority":"high"}');
    $finding['operation'] = 'PUT /orders';
    expect(ClientTest::generate($finding))->toBeNull();
});

it('checks the live fixture responses and the generated client exit codes', function () {
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/demo.php'), $output, $status);
    expect($status)->toBe(0)->and(implode("\n", $output))->toContain('received 201', 'received 400', '/priority');
});
