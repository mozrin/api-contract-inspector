<?php

declare(strict_types=1);

namespace Inspector;

use JsonSerializable;

final class Report implements JsonSerializable
{
    private const EXIT_CODES = ['compatible' => 0, 'breaking' => 1, 'inconclusive' => 2];
    private array $findings = [];

    public function add(
        string $severity,
        string $rule,
        string $operation,
        ?string $beforePointer,
        ?string $afterPointer,
        mixed $before,
        mixed $after,
        string $impact,
        ?object $example = null,
    ): void {
        $this->findings[] = [
            'severity' => $severity,
            'rule' => $rule,
            'operation' => $operation,
            'baseline' => ['pointer' => $beforePointer, 'value' => $before],
            'candidate' => ['pointer' => $afterPointer, 'value' => $after],
            'impact' => $impact,
            'example' => $example,
        ];
    }

    public function findings(): array
    {
        return $this->findings;
    }

    public function verdict(): string
    {
        $severities = array_column($this->findings, 'severity');
        return match (true) {
            in_array('breaking', $severities, true) => 'breaking',
            in_array('inconclusive', $severities, true) => 'inconclusive',
            default => 'compatible',
        };
    }

    public function exitCode(): int
    {
        return self::EXIT_CODES[$this->verdict()];
    }

    public function jsonSerialize(): array
    {
        return [
            'verdict' => $this->verdict(),
            'counts' => array_replace(
                array_fill_keys(['breaking', 'inconclusive', 'compatible', 'informational'], 0),
                array_count_values(array_column($this->findings, 'severity')),
            ),
            'findings' => $this->findings,
        ];
    }

    public function json(): string
    {
        return json_encode($this, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }
}
