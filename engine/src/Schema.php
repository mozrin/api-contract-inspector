<?php

declare(strict_types=1);

namespace Inspector;

use Opis\JsonSchema\Validator;
use stdClass;

final class Schema
{
    private const ANNOTATIONS = ['title', 'description', 'examples', 'example', 'default', '$comment'];
    private const SUPPORTED = ['type', 'properties', 'additionalProperties', 'required', 'enum', 'items'];
    private const TYPES = ['null', 'boolean', 'integer', 'number', 'string', 'array', 'object'];

    public function __construct(
        private readonly Report $report,
        private readonly string $operation,
        private readonly bool $request,
        private readonly Document $baseline,
        private readonly Document $candidate,
    ) {}

    public function compare(
        bool|stdClass $before,
        bool|stdClass $after,
        ?string $left,
        ?string $right,
        ?string $property = null,
        ?array $parents = null,
        bool $root = true,
    ): void {
        $unsupportedBefore = $this->unsupported($before, $left, true);
        $unsupportedAfter = $this->unsupported($after, $right, false);
        if ($unsupportedBefore || $unsupportedAfter) {
            return;
        }
        if (json_encode($before) === json_encode($after) && !is_object($before)) {
            return;
        }
        if (is_bool($before) || is_bool($after)) {
            $this->compareBoolean($before, $after, $left, $right, $property, $parents);
            return;
        }
        $typeA = $before->type ?? null;
        $typeB = $after->type ?? null;
        if ($typeA !== $typeB) {
            $narrowed = $typeA === null || ($typeA === 'number' && $typeB === 'integer');
            $widened = $typeB === null || ($typeB === 'number' && $typeA === 'integer');
            $severity = $this->severity($narrowed, $widened);
            if (isset($before->enum) || isset($after->enum)) {
                $severity = 'inconclusive';
            }
            $this->change($severity, 'type', $typeA === null ? $left : Pointer::child($left, 'type'),
                $typeB === null ? $right : Pointer::child($right, 'type'), $typeA, $typeB,
                $this->request ? 'A previously accepted value may fail the new type check.' : 'Clients may receive a different value type.');
            return;
        }
        if (isset($before->enum) || isset($after->enum)) {
            $this->compareEnum($before, $after, $left, $right);
            return;
        }
        if ($typeA === 'object') {
            $this->compareObject($before, $after, $left, $right, $root);
        } elseif ($typeA === 'array') {
            $this->compare($before->items ?? true, $after->items ?? true,
                is_object($before->items ?? null) ? $this->baseline->location($before->items) : (isset($before->items) ? Pointer::child($left, 'items') : $left),
                is_object($after->items ?? null) ? $this->candidate->location($after->items) : (isset($after->items) ? Pointer::child($right, 'items') : $right), root: false);
        }
        if (($before->description ?? null) !== ($after->description ?? null)) {
            $this->change('informational', 'description', $left, $right,
                $before->description ?? null, $after->description ?? null, 'The schema description changed.');
        }
    }

    public static function validate(mixed $schema, string $path): void
    {
        if (is_bool($schema)) {
            return;
        }
        if (!$schema instanceof stdClass) {
            throw new InvalidDocument($path, 'Expected a schema object or boolean.');
        }
        foreach (self::SUPPORTED as $key) {
            if (property_exists($schema, $key) && $schema->{$key} === null) {
                throw new InvalidDocument(Pointer::child($path, $key), 'Unexpected null schema constraint.');
            }
        }
        if (isset($schema->type)) {
            $types = (array) $schema->type;
            if (!$types || is_object($schema->type) || array_filter($types, fn ($type) => !is_string($type))
                || array_diff($types, self::TYPES) || count(array_unique($types)) !== count($types)) {
                throw new InvalidDocument(Pointer::child($path, 'type'), 'Invalid schema type.');
            }
        }
        if (isset($schema->properties) && !is_object($schema->properties)
            || isset($schema->required) && (!is_array($schema->required) || array_filter($schema->required, fn ($key) => !is_string($key)))
            || isset($schema->enum) && (!is_array($schema->enum) || !$schema->enum)) {
            throw new InvalidDocument($path, 'Invalid properties, required list or enum.');
        }
        if (isset($schema->required) && count(array_unique($schema->required)) !== count($schema->required)) {
            throw new InvalidDocument(Pointer::child($path, 'required'), 'Duplicate required property.');
        }
        foreach ($schema->properties ?? [] as $name => $property) {
            self::validate($property, Pointer::child(Pointer::child($path, 'properties'), $name));
        }
        foreach (['items', 'additionalProperties'] as $field) {
            if (isset($schema->{$field})) {
                self::validate($schema->{$field}, Pointer::child($path, $field));
            }
        }
    }

    private function unsupported(bool|stdClass $schema, ?string $path, bool $baseline): bool
    {
        if (is_bool($schema)) {
            return false;
        }
        $unknown = array_diff(array_keys((array) $schema), self::SUPPORTED, self::ANNOTATIONS);
        $type = $schema->type ?? null;
        if (is_array($type) || (isset($schema->additionalProperties) && !is_bool($schema->additionalProperties))
            || ($type !== 'object' && (isset($schema->properties) || isset($schema->required) || isset($schema->additionalProperties)))
            || ($type !== 'array' && isset($schema->items))) {
            $unknown[] = 'schema';
        }
        if (isset($schema->enum) && ($type === 'object' || $type === 'array'
            || array_filter($schema->enum, fn ($item) => is_object($item) || is_array($item)))) {
            $unknown[] = 'enum';
        }
        if (!$unknown) {
            return false;
        }
        $key = reset($unknown);
        $location = $key === 'schema' ? $path : Pointer::child($path, $key);
        $this->change('inconclusive', 'unsupported', $baseline ? $location : null, $baseline ? null : $location,
            $baseline ? $key : null, $baseline ? null : $key, 'This schema constraint requires manual review.');
        return true;
    }

    private function severity(bool $narrowed, bool $widened): string
    {
        if (!$narrowed && !$widened) {
            return 'inconclusive';
        }
        return ($this->request ? $narrowed : $widened) ? 'breaking' : 'compatible';
    }

    private function compareBoolean(
        bool|stdClass $before, bool|stdClass $after, ?string $left, ?string $right,
        ?string $property, ?array $parents,
    ): void {
        if ((is_object($before) && !(array) $before && $after === true)
            || (is_object($after) && !(array) $after && $before === true)) {
            return;
        }
        if (is_object($before) && !(array) $before) {
            $before = true;
        }
        if (is_object($after) && !(array) $after) {
            $after = true;
        }
        $narrowed = $before === true || $after === false;
        $severity = $this->severity($narrowed, !$narrowed);
        $example = null;
        $rule = 'property';
        $impact = $this->request ? 'The set of accepted request values changed.' : 'The set of possible response values changed.';
        if ($property !== null && $before === true && is_object($after) && (isset($after->type) || isset($after->enum))) {
            $rule = 'property-narrowed';
            $impact = $this->request
                ? 'Clients that already send this property may fail validation when its value has a different type.'
                : 'The server now constrains a previously unrestricted response property.';
            if ($this->request && $parents && isset($after->type)) {
                $example = $this->witness($property, $after->type, $parents);
            }
        } elseif ($property !== null && $before === false) {
            $rule = 'property-allowed';
            $impact = 'The property was previously prohibited and is now allowed.';
        } elseif ($property !== null && $after === false) {
            $rule = 'property-prohibited';
            $impact = 'The property is no longer allowed.';
        }
        if ($property !== null) {
            $impact = $property.' — '.$impact;
        }
        $this->change($severity, $rule, $left, $right, $before, $after, $impact, $example);
    }

    private function witness(string $property, string $type, array $parents): ?object
    {
        $payload = (object) [$property => $type === 'string' ? 1 : 'high'];
        [$before, $after] = $parents;
        if (!$this->safeForValidation($before) || !$this->safeForValidation($after)) {
            return null;
        }
        $validator = new Validator();
        return $validator->validate($payload, $before)->isValid()
            && !$validator->validate($payload, $after)->isValid() ? $payload : null;
    }

    private function safeForValidation(mixed $value): bool
    {
        if (!is_object($value) && !is_array($value)) {
            return true;
        }
        foreach ($value as $key => $child) {
            if (str_starts_with((string) $key, '$') || !$this->safeForValidation($child)) {
                return false;
            }
        }
        return true;
    }

    private function compareObject(stdClass $before, stdClass $after, string $left, string $right, bool $root): void
    {
        $a = (array) ($before->properties ?? []);
        $b = (array) ($after->properties ?? []);
        $requiredA = $before->required ?? [];
        $requiredB = $after->required ?? [];
        $keys = array_unique([...array_keys($a), ...array_keys($b), ...$requiredA, ...$requiredB]);
        sort($keys, SORT_STRING);
        foreach ($keys as $key) {
            $key = (string) $key;
            $wasRequired = in_array($key, $requiredA, true);
            $isRequired = in_array($key, $requiredB, true);
            if ($wasRequired !== $isRequired) {
                $this->change($this->severity($isRequired, !$isRequired), 'required',
                    $wasRequired ? Pointer::child($left, 'required') : $left,
                    $isRequired ? Pointer::child($right, 'required') : $right,
                    $wasRequired ? $key : null, $isRequired ? $key : null,
                    $this->request ? $key.($isRequired ? ' is now required in requests.' : ' is now optional in requests.')
                        : $key.($isRequired ? ' is now guaranteed in responses.' : ' is no longer guaranteed in responses.'));
            }
            $old = $a[$key] ?? $before->additionalProperties ?? true;
            $new = $b[$key] ?? $after->additionalProperties ?? true;
            $oldPath = array_key_exists($key, $a) ? Pointer::child(Pointer::child($left, 'properties'), $key)
                : (isset($before->additionalProperties) ? Pointer::child($left, 'additionalProperties') : $left);
            $newPath = array_key_exists($key, $b) ? Pointer::child(Pointer::child($right, 'properties'), $key)
                : (isset($after->additionalProperties) ? Pointer::child($right, 'additionalProperties') : $right);
            if (is_object($old)) {
                $oldPath = $this->baseline->location($old);
            }
            if (is_object($new)) {
                $newPath = $this->candidate->location($new);
            }
            $this->compare($old, $new, $oldPath, $newPath, $key, $root ? [$before, $after] : null, false);
        }
        $openA = $before->additionalProperties ?? true;
        $openB = $after->additionalProperties ?? true;
        if ($openA !== $openB) {
            $this->change($this->severity(!$openB, $openB), 'additional-properties',
                isset($before->additionalProperties) ? Pointer::child($left, 'additionalProperties') : $left,
                isset($after->additionalProperties) ? Pointer::child($right, 'additionalProperties') : $right,
                $openA, $openB, 'The contract changed how it handles unspecified properties.');
        }
    }

    private function compareEnum(stdClass $before, stdClass $after, string $left, string $right): void
    {
        $a = $before->enum ?? null;
        $b = $after->enum ?? null;
        $removed = $b !== null && ($a === null || array_filter($a, fn ($v) => !in_array($v, $b, true)));
        $added = $a !== null && ($b === null || array_filter($b, fn ($v) => !in_array($v, $a, true)));
        if ($removed || $added) {
            $this->change($this->severity((bool) $removed, (bool) $added), 'enum',
                $a === null ? $left : Pointer::child($left, 'enum'), $b === null ? $right : Pointer::child($right, 'enum'),
                $a, $b, $this->request ? 'The accepted request values changed.' : 'The possible response values changed.');
        }
    }

    private function change(
        string $severity, string $rule, ?string $left, ?string $right, mixed $before,
        mixed $after, string $impact, ?object $example = null,
    ): void {
        $this->report->add($severity, ($this->request ? 'request.' : 'response.').$rule,
            $this->operation, $left, $right, $before, $after, $impact, $example);
    }
}
