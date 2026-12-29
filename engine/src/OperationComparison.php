<?php

declare(strict_types=1);

namespace Inspector;

use stdClass;

final class OperationComparison
{
    public function __construct(private readonly Report $report, private readonly string $name) {}

    public function compare(Operation $a, Operation $b): void
    {
        $this->security($a, $b);
        $this->parameters($a, $b);
        $this->body($a, $b);
        $this->responses($a, $b);
        foreach (['summary', 'description', 'operationId', 'deprecated'] as $key) {
            $old = $a->operation->{$key} ?? null;
            $new = $b->operation->{$key} ?? null;
            if ($old !== $new) {
                $this->add('informational', 'operation.'.$key, $old === null ? null : $a->pointer.'/'.$key,
                    $new === null ? null : $b->pointer.'/'.$key, $old, $new, 'Operation metadata changed.');
            }
        }
        foreach (['callbacks', 'servers'] as $key) {
            if (($a->operation->{$key} ?? null) != ($b->operation->{$key} ?? null)) {
                $this->add('inconclusive', 'operation.'.$key, $a->pointer, $b->pointer, null, null,
                    'This operation change requires manual review.');
            }
        }
    }

    private function security(Operation $a, Operation $b): void
    {
        if ($a->security != $b->security) {
            $breaking = !$this->covers($a->security, $b->security);
            $this->add($breaking ? 'breaking' : 'compatible', 'security.requirements',
                $a->securityPointer, $b->securityPointer, $a->security, $b->security,
                $breaking ? 'An existing credential may lack a newly required scheme or scope.' : 'Existing credentials still meet the documented requirements.');
        }
        foreach ($a->security as $alternative) {
            foreach ($alternative as $name => $scopes) {
                $old = $a->document->root->components->securitySchemes->{$name} ?? null;
                $new = $b->document->root->components->securitySchemes->{$name} ?? null;
                if ($old != $new && $new !== null && $old !== null) {
                    $this->add('inconclusive', 'security.scheme', $a->document->location($old),
                        $b->document->location($new), $old, $new, 'A security scheme definition changed.');
                }
            }
        }
    }

    private function covers(array $old, array $new): bool
    {
        foreach ($old as $existing) {
            foreach ($new as $candidate) {
                foreach ($candidate as $scheme => $scopes) {
                    if (!isset($existing->{$scheme}) || array_diff($scopes, $existing->{$scheme})) {
                        continue 2;
                    }
                }
                continue 2;
            }
            return false;
        }
        return true;
    }

    private function parameters(Operation $a, Operation $b): void
    {
        $keys = array_unique([...array_keys($a->parameters), ...array_keys($b->parameters)]);
        sort($keys, SORT_STRING);
        foreach ($keys as $key) {
            $old = $a->parameters[$key] ?? null;
            $new = $b->parameters[$key] ?? null;
            $left = $old ? $a->document->location($old) : null;
            $right = $new ? $b->document->location($new) : null;
            $wasRequired = $old->required ?? false;
            $required = $new->required ?? false;
            if ($wasRequired !== $required || !$old || !$new) {
                $this->add(!$new ? 'inconclusive' : ($required ? 'breaking' : 'compatible'),
                    'request.parameter', $left, $right, $old, $new,
                    !$new ? 'The server may no longer honor this parameter.' : ($required
                        ? 'Requests omitting this parameter may now fail.' : 'The parameter is optional.'));
            }
            if (!$old || !$new) {
                continue;
            }
            foreach (['style', 'explode', 'allowReserved', 'content'] as $attribute) {
                if (($old->{$attribute} ?? null) != ($new->{$attribute} ?? null)) {
                    $this->add('inconclusive', 'request.serialization', $left, $right, $old, $new,
                        'Parameter serialization changed.');
                }
            }
            if (isset($old->schema, $new->schema)) {
                $this->schema($a, $b, $old, $new, true, false);
            }
        }
    }

    private function body(Operation $a, Operation $b): void
    {
        $old = $a->body;
        $new = $b->body;
        $left = $old ? $a->document->location($old) : null;
        $right = $new ? $b->document->location($new) : null;
        $wasRequired = $old->required ?? false;
        $required = $new->required ?? false;
        if ($wasRequired !== $required || !$old !== !$new) {
            $this->add(!$new ? 'inconclusive' : ($required ? 'breaking' : 'compatible'), 'request.body',
                $left, $right, $wasRequired, $required, !$new ? 'The operation no longer documents a request body.'
                    : ($required ? 'Clients must now send a request body.' : 'The request body is optional.'));
        }
        if ($old && $new) {
            $this->content($a, $b, $old, $new, true);
        }
    }

    private function responses(Operation $a, Operation $b): void
    {
        $statuses = array_unique([...array_keys($a->responses), ...array_keys($b->responses)]);
        sort($statuses, SORT_STRING);
        foreach ($statuses as $status) {
            $old = $a->responses[$status] ?? null;
            $new = $b->responses[$status] ?? null;
            $left = $old ? $a->document->location($old) : null;
            $right = $new ? $b->document->location($new) : null;
            if (!$old || !$new) {
                $ambiguous = isset($a->responses['default']) || isset($b->responses['default'])
                    || isset($a->responses[((string) $status)[0].'XX']) || isset($b->responses[((string) $status)[0].'XX']);
                $this->add($ambiguous ? 'inconclusive' : ($new ? 'breaking' : 'compatible'), 'response.status',
                    $left, $right, $old ? $status : null, $new ? $status : null,
                    $new ? 'Clients may encounter an undocumented status code.' : 'The response status is no longer listed.');
                continue;
            }
            if (($old->headers ?? null) != ($new->headers ?? null) || ($old->links ?? null) != ($new->links ?? null)) {
                $this->add('inconclusive', 'response.metadata', $left, $right, null, null, 'Response headers or links changed.');
            }
            $this->content($a, $b, $old, $new, false);
        }
    }

    private function content(Operation $a, Operation $b, stdClass $old, stdClass $new, bool $request): void
    {
        $before = (array) ($old->content ?? []);
        $after = (array) ($new->content ?? []);
        $types = array_unique([...array_keys($before), ...array_keys($after)]);
        sort($types, SORT_STRING);
        foreach ($types as $type) {
            $x = $before[$type] ?? null;
            $y = $after[$type] ?? null;
            $left = $x ? $a->document->location($x) : null;
            $right = $y ? $b->document->location($y) : null;
            if (!$x || !$y) {
                $breaking = $request ? !$y : !$x;
                $this->add(str_contains($type, '*') ? 'inconclusive' : ($breaking ? 'breaking' : 'compatible'),
                    $request ? 'request.media' : 'response.media', $left, $right, $x ? $type : null, $y ? $type : null,
                    $request ? 'The accepted request media types changed.' : 'The possible response media types changed.');
                continue;
            }
            if (($x->encoding ?? null) != ($y->encoding ?? null)) {
                $this->add('inconclusive', 'request.encoding', $left, $right, null, null, 'The media encoding changed.');
            }
            $this->schema($a, $b, $x, $y, $request, $type === 'application/json');
        }
    }

    private function schema(Operation $a, Operation $b, stdClass $x, stdClass $y, bool $request, bool $jsonBody): void
    {
        $old = $x->schema ?? true;
        $new = $y->schema ?? true;
        $left = is_object($old) ? $a->document->location($old) : $a->document->location($x).(isset($x->schema) ? '/schema' : '');
        $right = is_object($new) ? $b->document->location($new) : $b->document->location($y).(isset($y->schema) ? '/schema' : '');
        (new Schema($this->report, $this->name, $request, $a->document, $b->document))->compare($old, $new, $left, $right, root: $jsonBody);
    }

    private function add(string $severity, string $rule, ?string $left, ?string $right, mixed $before, mixed $after, string $impact): void
    {
        $this->report->add($severity, $rule, $this->name, $left, $right, $before, $after, $impact);
    }
}
