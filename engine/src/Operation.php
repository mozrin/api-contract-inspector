<?php

declare(strict_types=1);

namespace Inspector;

use stdClass;

final class Operation
{
    public readonly string $pointer;
    public readonly array $parameters;
    public readonly array $security;
    public readonly string $securityPointer;
    public readonly array $responses;
    public readonly ?stdClass $body;

    public function __construct(
        public readonly Document $document,
        public readonly stdClass $path,
        public readonly stdClass $operation,
    ) {
        $this->pointer = $document->location($operation);
        $this->parameters = $this->parameters($path);
        $this->securityPointer = isset($operation->security) ? $this->pointer.'/security' : '/security';
        $this->security = $this->security($operation->security ?? $document->root->security ?? []);
        $body = $operation->requestBody ?? null;
        if ($body !== null && (!$body instanceof stdClass || !is_object($body->content ?? null)
            || !is_bool($body->required ?? false))) {
            throw new InvalidDocument($this->pointer.'/requestBody', 'Expected a request body with a content object.');
        }
        $this->body = $body;
        if ($body) {
            $this->validateContent($body);
        }
        if (!is_object($operation->responses ?? null) || !(array) $operation->responses) {
            throw new InvalidDocument($this->pointer.'/responses', 'Expected a nonempty responses object.');
        }
        $responses = [];
        foreach ($operation->responses as $status => $response) {
            if (str_starts_with((string) $status, 'x-')) {
                continue;
            }
            if (!$response instanceof stdClass || !is_string($response->description ?? null)
                || !preg_match('/^(?:[1-5][0-9]{2}|[1-5]XX|default)$/D', (string) $status)) {
                throw new InvalidDocument(Pointer::child($this->pointer.'/responses', $status), 'Expected a status and response description.');
            }
            $this->validateContent($response);
            $responses[$status] = $response;
        }
        $this->responses = $responses;
    }

    private function validateContent(stdClass $owner): void
    {
        if (!isset($owner->content)) {
            return;
        }
        $path = $this->document->location($owner).'/content';
        if (!is_object($owner->content)) {
            throw new InvalidDocument($path, 'Expected a media type map.');
        }
        foreach ($owner->content as $type => $media) {
            if (!$media instanceof stdClass) {
                throw new InvalidDocument(Pointer::child($path, $type), 'Expected a media type object.');
            }
            if (property_exists($media, 'schema')) {
                Schema::validate($media->schema, $this->document->location($media).'/schema');
            }
        }
    }

    private function parameters(stdClass $path): array
    {
        $parameters = [];
        foreach ([$path, $this->operation] as $owner) {
            $list = $owner->parameters ?? [];
            if (!is_array($list)) {
                throw new InvalidDocument($this->document->location($owner).'/parameters', 'Expected a list of parameters.');
            }
            $seen = [];
            foreach ($list as $parameter) {
                if (!$parameter instanceof stdClass || !is_string($parameter->name ?? null)
                    || !in_array($parameter->in ?? null, ['path', 'header', 'query', 'cookie'], true)
                    || !is_bool($parameter->required ?? false)
                    || ($parameter->in === 'path' && !($parameter->required ?? false))
                    || (!isset($parameter->schema) && !isset($parameter->content))) {
                    throw new InvalidDocument($this->document->location($owner).'/parameters', 'Invalid parameter declaration.');
                }
                if (property_exists($parameter, 'schema')) {
                    Schema::validate($parameter->schema, $this->document->location($parameter).'/schema');
                }
                $name = $parameter->in === 'header' ? strtolower($parameter->name) : $parameter->name;
                $key = $parameter->in.' '.$name;
                if (isset($seen[$key])) {
                    throw new InvalidDocument($this->document->location($parameter), 'Duplicate parameter.');
                }
                $seen[$key] = true;
                $parameters[$key] = $parameter;
            }
        }
        ksort($parameters, SORT_STRING);
        return $parameters;
    }

    private function security(mixed $list): array
    {
        if (!is_array($list)) {
            throw new InvalidDocument($this->securityPointer, 'Expected a list of security alternatives.');
        }
        $alternatives = [];
        foreach ($list ?: [new stdClass()] as $requirement) {
            if (!$requirement instanceof stdClass) {
                throw new InvalidDocument($this->securityPointer, 'Expected a security requirement object.');
            }
            $schemes = (array) $requirement;
            foreach ($schemes as $name => $scopes) {
                if (!is_array($scopes) || array_filter($scopes, fn ($scope) => !is_string($scope))) {
                    throw new InvalidDocument($this->securityPointer, 'Expected a list of scope names.');
                }
                sort($scopes, SORT_STRING);
                $schemes[$name] = $scopes;
            }
            $alternatives[] = (object) $schemes;
        }
        usort($alternatives, fn ($a, $b) => json_encode($a) <=> json_encode($b));
        return $alternatives;
    }
}
