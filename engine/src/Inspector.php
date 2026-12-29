<?php

declare(strict_types=1);

namespace Inspector;

use stdClass;

final class Inspector
{
    private const METHODS = ['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace'];

    public function compare(string $baseline, string $candidate): Report
    {
        $old = new Document($baseline);
        $new = new Document($candidate);
        $report = new Report();
        if (!str_starts_with($old->version, '3.1.') || !str_starts_with($new->version, '3.1.')) {
            $report->add('inconclusive', 'document.version', '', '/openapi', '/openapi',
                $old->version, $new->version, 'Only comparisons within OpenAPI 3.1 are supported.');
            return $report;
        }
        foreach ([$old, $new] as $index => $document) {
            $dialect = $document->root->jsonSchemaDialect ?? 'https://spec.openapis.org/oas/3.1/dialect/base';
            if (!in_array($dialect, ['https://spec.openapis.org/oas/3.1/dialect/base', 'https://json-schema.org/draft/2020-12/schema'], true)) {
                $report->add('inconclusive', 'document.dialect', '', $index ? null : '/jsonSchemaDialect',
                    $index ? '/jsonSchemaDialect' : null, $index ? null : $dialect, $index ? $dialect : null,
                    'The declared schema dialect is outside the supported subset.');
                return $report;
            }
            foreach ($document->uncertainties as $pointer => $reason) {
                $report->add('inconclusive', 'document.reference', '', $index ? null : $pointer,
                    $index ? $pointer : null, null, null, $reason);
            }
            foreach (['webhooks', 'servers'] as $key) {
                if (isset($document->root->{$key}) && ($old->root->{$key} ?? null) != ($new->root->{$key} ?? null)) {
                    $report->add('inconclusive', 'document.'.$key, '', $index ? null : '/'.$key,
                        $index ? '/'.$key : null, null, null, 'Changes to this part of the contract require manual review.');
                }
            }
        }
        $a = $this->operations($old);
        $b = $this->operations($new);
        $keys = array_unique([...array_keys($a), ...array_keys($b)]);
        sort($keys, SORT_STRING);
        foreach ($keys as $name) {
            if (!isset($a[$name]) || !isset($b[$name])) {
                $report->add(isset($a[$name]) ? 'breaking' : 'compatible', 'operation.'.(isset($a[$name]) ? 'removed' : 'added'),
                    $name, $a[$name]->pointer ?? null, $b[$name]->pointer ?? null, isset($a[$name]), isset($b[$name]),
                    isset($a[$name]) ? 'Existing clients can no longer call this operation.' : 'A new operation is available.');
                continue;
            }
            (new OperationComparison($report, $name))->compare($a[$name], $b[$name]);
        }
        return $report;
    }

    private function operations(Document $document): array
    {
        $operations = [];
        foreach ($document->root->paths ?? [] as $path => $item) {
            if (str_starts_with((string) $path, 'x-')) {
                continue;
            }
            if (!str_starts_with((string) $path, '/') || !$item instanceof stdClass) {
                throw new InvalidDocument(Pointer::child('/paths', $path), 'Expected a path starting with / and an object.');
            }
            if (property_exists($item, '$ref')) {
                continue;
            }
            foreach (self::METHODS as $method) {
                if (!property_exists($item, $method)) {
                    continue;
                }
                $operation = $item->{$method};
                if (!$operation instanceof stdClass) {
                    throw new InvalidDocument(Pointer::child($document->location($item), $method), 'Expected an operation object.');
                }
                $operations[strtoupper($method).' '.$path] = new Operation($document, $item, $operation);
            }
        }
        return $operations;
    }
}
