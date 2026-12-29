<?php

declare(strict_types=1);

use Inspector\Document;
use Inspector\Inspector;
use Inspector\InvalidDocument;

function contract(string $side = 'baseline'): object
{
    return json_decode(file_get_contents(__DIR__."/fixtures/$side.json"), false, 64, JSON_THROW_ON_ERROR);
}

function compareContracts(object $old, object $new): \Inspector\Report
{
    return (new Inspector())->compare(json_encode($old), json_encode($new));
}

function schemaOf(object $contract): object
{
    return $contract->paths->{'/orders'}->post->requestBody->content->{'application/json'}->schema;
}

it('proves the open object narrowing with a verified string witness', function () {
    $report = compareContracts(contract(), contract('candidate'));
    expect($report->exitCode())->toBe(1)
        ->and($report->findings())->toHaveCount(1)
        ->and($report->findings()[0]['example']->priority)->toBe('high')
        ->and($report->findings()[0]['baseline']['pointer'])->toEndWith('/additionalProperties')
        ->and($report->findings()[0]['candidate']['pointer'])->toBe('/paths/~1orders/post/requestBody/content/application~1json/schema/properties/priority');
});

it('compares the effective property constraint in both directions', function (
    ?bool $additionalProperties,
    object $property,
    int $requestExit,
    int $responseExit,
) {
    $baseline = contract();
    $candidate = contract();
    foreach ([$baseline, $candidate] as $document) {
        $schema = schemaOf($document);
        if ($additionalProperties === null) {
            unset($schema->additionalProperties);
        } else {
            $schema->additionalProperties = $additionalProperties;
        }
    }
    schemaOf($candidate)->properties = (object) ['priority' => $property];

    $request = compareContracts($baseline, $candidate);
    expect($request->exitCode())->toBe($requestExit)
        ->and(compareContracts($candidate, $baseline)->exitCode())->toBe($responseExit);

    foreach ([$baseline, $candidate] as $document) {
        $operation = $document->paths->{'/orders'}->post;
        $operation->responses->{'201'}->content = $operation->requestBody->content;
        unset($operation->requestBody);
    }
    $response = compareContracts($baseline, $candidate);
    expect($response->exitCode())->toBe($responseExit)
        ->and(compareContracts($candidate, $baseline)->exitCode())->toBe($requestExit);

    if ($requestExit === 0 && $responseExit === 0) {
        expect($request->findings())->toBeEmpty()->and($response->findings())->toBeEmpty();
    }
})->with([
    'implicit open, empty' => [null, new stdClass(), 0, 0],
    'explicit open, empty' => [true, new stdClass(), 0, 0],
    'implicit open, description' => [null, (object) ['description' => 'Optional priority'], 0, 0],
    'explicit open, annotations' => [true, (object) [
        'title' => 'Priority', 'description' => 'Optional priority', 'default' => 1,
        'example' => 'high', 'examples' => [1, 2], '$comment' => 'Client hint',
    ], 0, 0],
    'closed, empty' => [false, new stdClass(), 0, 1],
    'closed, description' => [false, (object) ['description' => 'Optional priority'], 0, 1],
    'open, integer with description' => [true, (object) ['type' => 'integer', 'description' => 'Priority'], 1, 0],
    'closed, integer' => [false, (object) ['type' => 'integer'], 0, 1],
    'unsupported keyword with description' => [true, (object) ['minimum' => 1, 'description' => 'Priority'], 2, 2],
]);

it('still reports a newly required annotation-only property', function () {
    $candidate = contract();
    schemaOf($candidate)->properties = (object) ['priority' => (object) ['description' => 'Priority']];
    schemaOf($candidate)->required = ['priority'];

    $report = compareContracts(contract(), $candidate);
    expect($report->exitCode())->toBe(1)
        ->and(array_column($report->findings(), 'rule'))->toBe(['request.required']);
});

it('distinguishes widening a closed baseline from narrowing an open baseline', function () {
    $a = contract();
    $b = contract('candidate');
    schemaOf($a)->additionalProperties = false;
    schemaOf($b)->additionalProperties = false;
    $report = compareContracts($a, $b);
    expect($report->exitCode())->toBe(0)->and($report->findings()[0]['rule'])->toBe('request.property-allowed');
});

it('keeps reports byte identical across JSON and YAML mapping order', function () {
    $yaml = <<<'YAML'
paths:
  /orders:
    post:
      responses:
        '400': {description: Invalid request}
        '201': {description: Order created}
      requestBody:
        content:
          application/json:
            schema:
              additionalProperties: true
              type: object
        required: true
info: {version: '1.0.0', title: Orders}
openapi: 3.1.0
YAML;
    $candidate = json_encode(contract('candidate'));
    $report = (new Inspector())->compare($yaml, $candidate);
    expect($report->json())->toBe(compareContracts(contract(), contract('candidate'))->json());
});

it('reports a mixed verdict without erasing a proven break', function () {
    $a = contract();
    $b = contract('candidate');
    $a->paths->{'/orders'}->post->responses->{'201'}->content = json_decode('{"application/json":{"schema":{"type":"string"}}}');
    $b->paths->{'/orders'}->post->responses->{'201'}->content = json_decode('{"application/json":{"schema":{"oneOf":[{"type":"string"}]}}}');
    $report = compareContracts($a, $b);
    expect($report->exitCode())->toBe(1)
        ->and(array_column($report->findings(), 'severity'))->toBe(['breaking', 'inconclusive']);
});

it('treats unsupported versions and dialects as inconclusive', function () {
    $a = contract();
    $b = contract();
    $b->openapi = '3.0.3';
    expect(compareContracts($a, $b)->exitCode())->toBe(2)
        ->and(compareContracts($b, $b)->exitCode())->toBe(2);
    $b->openapi = '3.1.1';
    $b->jsonSchemaDialect = 'https://example.invalid/schema';
    expect(compareContracts($a, $b)->exitCode())->toBe(2);
});

it('checks request and response enum changes in opposite directions', function () {
    $a = contract();
    $b = contract();
    foreach ([$a, $b] as $index => $doc) {
        $schema = (object) ['type' => 'string', 'enum' => $index ? ['A'] : ['A', 'B']];
        $media = $doc->paths->{'/orders'}->post->requestBody->content->{'application/json'};
        $media->schema = $schema;
        $doc->paths->{'/orders'}->post->responses->{'201'}->content = (object) ['application/json' => $media];
    }
    expect(array_column(compareContracts($a, $b)->findings(), 'severity'))->toBe(['breaking', 'compatible'])
        ->and(array_column(compareContracts($b, $a)->findings(), 'severity'))->toBe(['compatible', 'breaking']);
});

it('detects required request parameters and removed response guarantees', function () {
    $a = contract();
    $b = contract();
    $b->paths->{'/orders'}->post->parameters = [json_decode('{"name":"key","in":"query","required":true,"schema":{"type":"string"}}')];
    $a->paths->{'/orders'}->post->responses->{'201'}->content = json_decode('{"application/json":{"schema":{"type":"object","required":["id"]}}}');
    $b->paths->{'/orders'}->post->responses->{'201'}->content = json_decode('{"application/json":{"schema":{"type":"object"}}}');
    expect(array_column(compareContracts($a, $b)->findings(), 'severity'))->toBe(['breaking', 'breaking']);
});

it('honors inherited auth, operation overrides and alternative schemes', function () {
    $a = contract();
    $b = contract();
    $a->security = [objectWithScope('read'), (object) ['token' => []]];
    $b->security = [objectWithScope('write'), (object) ['token' => []]];
    expect(compareContracts($a, $b)->exitCode())->toBe(1);
    $b->paths->{'/orders'}->post->security = [];
    expect(compareContracts($a, $b)->exitCode())->toBe(0);
});

function objectWithScope(string $scope): object
{
    return (object) ['oauth' => [$scope]];
}

it('resolves internal pointers and detects recursion', function () {
    $a = contract();
    $b = contract('candidate');
    $b->components = (object) ['schemas' => (object) ['A/B' => schemaOf($b)]];
    $b->paths->{'/orders'}->post->requestBody->content->{'application/json'}->schema = (object) ['$ref' => '#/components/schemas/A~1B'];
    expect(compareContracts($a, $b)->exitCode())->toBe(1);
    $b->components->schemas->{'A/B'}->properties->item = (object) ['$ref' => '#/components/schemas/A~1B'];
    expect(compareContracts($b, $b)->exitCode())->toBe(2);
});

it('rejects invalid inputs and unsafe references', function (string $input) {
    expect(fn () => new Document($input))->toThrow(InvalidDocument::class);
})->with([
    'invalid JSON' => ['{"openapi":'],
    'oversized' => [str_repeat('x', Document::MAX_BYTES + 1)],
    'depth' => [str_repeat('[', 50).str_repeat(']', 50)],
    'YAML alias' => ["openapi: 3.1.0\ninfo: &info {title: Sample, version: '1'}\npaths: {}\nx-test: *info"],
    'external file' => ['{"openapi":"3.1.0","info":{"title":"Test","version":"1"},"paths":{},"components":{"schemas":{"test":{"$ref":"file:///tmp/a.yaml"}}}}'],
    'external URL' => ['{"openapi":"3.1.0","info":{"title":"Test","version":"1"},"paths":{},"components":{"schemas":{"test":{"$ref":"https://example.invalid/schema"}}}}'],
    'unresolved' => ['{"openapi":"3.1.0","info":{"title":"Test","version":"1"},"paths":{},"components":{"schemas":{"test":{"$ref":"#/missing"}}}}'],
]);

it('rejects malformed schema shapes even on a newly added operation', function () {
    $a = contract();
    $b = contract();
    $a->paths = new stdClass();
    schemaOf($b)->properties = (object) ['priority' => (object) ['type' => 'invalid']];
    expect(fn () => compareContracts($a, $b))->toThrow(InvalidDocument::class);
});

it('does not export a nested property as an entire request body', function () {
    $a = contract();
    $b = contract();
    schemaOf($a)->properties = (object) ['nested' => (object) ['type' => 'object']];
    schemaOf($b)->properties = (object) ['nested' => schemaOf(contract('candidate'))];
    $report = compareContracts($a, $b);
    expect($report->exitCode())->toBe(1)->and($report->findings()[0]['example'])->toBeNull();
});

it('bounds reference expansion', function () {
    $doc = contract();
    $doc->components = (object) ['schemas' => (object) ['X' => (object) ['type' => 'string']]];
    $doc->{'x-many'} = array_fill(0, 257, (object) ['$ref' => '#/components/schemas/X']);
    expect(fn () => new Document(json_encode($doc)))->toThrow(InvalidDocument::class, 'Reference traversal limit exceeded.');
});
