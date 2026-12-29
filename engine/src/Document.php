<?php

declare(strict_types=1);

namespace Inspector;

use JsonException;
use SplObjectStorage;
use stdClass;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final class Document
{
    public const MAX_BYTES = 524288;
    public const MAX_DEPTH = 48;
    private const MAX_NODES = 40000;
    private const MAX_REFERENCES = 256;
    private const MAX_CHAIN = 16;

    private int $nodes = 0;
    private int $references = 0;
    private SplObjectStorage $locations;
    public readonly stdClass $root;
    public readonly string $version;
    public array $uncertainties = [];

    public function __construct(string $input)
    {
        $this->locations = new SplObjectStorage();
        $raw = $this->decode($input);
        $this->version = $raw->openapi ?? '';
        if (!preg_match('/^3\.[0-9]+\.[0-9]+$/D', $this->version)) {
            throw new InvalidDocument('/openapi', 'Expected an OpenAPI 3.x version.');
        }
        if (!is_object($raw->info ?? null) || !is_string($raw->info->title ?? null)
            || !is_string($raw->info->version ?? null)) {
            throw new InvalidDocument('/info', 'Expected an info object with title and version strings.');
        }
        if (!isset($raw->paths) && !isset($raw->components) && !isset($raw->webhooks)) {
            throw new InvalidDocument('/paths', 'Expected paths, components or webhooks.');
        }
        if (isset($raw->paths) && !is_object($raw->paths)) {
            throw new InvalidDocument('/paths', 'Expected an object of paths.');
        }
        $this->root = $this->expand($raw, $raw, '', [], 0);
        if (isset($this->root->components) && !is_object($this->root->components)) {
            throw new InvalidDocument('/components', 'Expected an object of components.');
        }
    }

    public function location(stdClass $object): string
    {
        return $this->locations[$object];
    }

    private function decode(string $input): stdClass
    {
        if (strlen($input) > self::MAX_BYTES) {
            throw new InvalidDocument('', 'Document exceeds 512 KiB.');
        }
        if (preg_match('//u', $input) !== 1) {
            throw new InvalidDocument('', 'Expected UTF-8 input.');
        }
        $input = ltrim($input);
        if (str_starts_with($input, "\xEF\xBB\xBF")) {
            $input = ltrim(substr($input, 3));
        }
        try {
            if (str_starts_with($input, '{') || str_starts_with($input, '[')) {
                $value = json_decode($input, false, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
            } else {
                $flags = Yaml::PARSE_OBJECT_FOR_MAP | Yaml::PARSE_EXCEPTION_ON_ALIAS
                    | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE | Yaml::PARSE_DATETIME;
                $value = Yaml::parse($input, $flags, self::MAX_DEPTH, 0);
            }
        } catch (JsonException | ParseException $error) {
            throw new InvalidDocument('', $error instanceof JsonException
                ? 'Invalid JSON or excessive nesting.'
                : 'Invalid YAML, excessive nesting or a prohibited alias.');
        }
        if (!$value instanceof stdClass || !is_string($value->openapi ?? null)) {
            throw new InvalidDocument('/openapi', 'Expected an OpenAPI document with a version string.');
        }
        return $value;
    }

    private function expand(stdClass $root, mixed $value, string $path, array $chain, int $depth): mixed
    {
        if (++$this->nodes > self::MAX_NODES || $depth > self::MAX_DEPTH) {
            throw new InvalidDocument($path, 'Document exceeds the node or nesting limit.');
        }
        if ((is_float($value) && !is_finite($value)) || (is_object($value) && !$value instanceof stdClass)) {
            throw new InvalidDocument($path, 'Expected a JSON-compatible value.');
        }
        if (!is_array($value) && !is_object($value)) {
            return $value;
        }
        if (is_object($value) && property_exists($value, '$ref')) {
            $ref = $value->{'$ref'};
            $source = Pointer::child($path, '$ref');
            if (!is_string($ref) || !str_starts_with($ref, '#/') || preg_match('/%(?![0-9A-Fa-f]{2})/', $ref)) {
                throw new InvalidDocument($source, 'Only internal JSON Pointer references are accepted.');
            }
            if (++$this->references > self::MAX_REFERENCES || count($chain) >= self::MAX_CHAIN) {
                throw new InvalidDocument($source, 'Reference traversal limit exceeded.');
            }
            $targetPath = rawurldecode(substr($ref, 1));
            if (preg_match('//u', $targetPath) !== 1) {
                throw new InvalidDocument($source, 'Invalid UTF-8 in the reference.');
            }
            if (in_array($targetPath, $chain, true) || count((array) $value) > 1) {
                $this->uncertainties[$source] = 'Recursive references and reference siblings require manual review.';
                $this->locations[$value] = $path;
                return $value;
            }
            $target = $root;
            foreach (explode('/', substr($targetPath, 1)) as $encoded) {
                $key = str_replace(['~1', '~0'], ['/', '~'], $encoded);
                if (preg_match('/~(?![01])/', $encoded) || str_contains($key, "\0")) {
                    throw new InvalidDocument($source, 'Invalid JSON Pointer escape.');
                }
                if (is_object($target) && property_exists($target, $key)) {
                    $target = $target->{$key};
                } elseif (is_array($target) && array_key_exists($key, $target)) {
                    $target = $target[$key];
                } else {
                    throw new InvalidDocument($source, 'Unresolved internal reference.');
                }
            }
            if (!is_object($target) && !is_bool($target)) {
                throw new InvalidDocument($source, 'Expected a referenced object or boolean schema.');
            }
            return $this->expand($root, $target, $targetPath, [...$chain, $targetPath], $depth + 1);
        }
        $entries = (array) $value;
        if (is_object($value)) {
            ksort($entries, SORT_STRING);
        }
        foreach ($entries as $key => $child) {
            $entries[$key] = $this->expand($root, $child, Pointer::child($path, $key), $chain, $depth + 1);
        }
        if (is_array($value)) {
            return $entries;
        }
        $result = (object) $entries;
        $this->locations[$result] = $path;
        return $result;
    }
}
