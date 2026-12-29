<?php

declare(strict_types=1);

namespace Inspector;

final class Pointer
{
    public static function child(string $parent, string|int $key): string
    {
        return $parent.'/'.str_replace(['~', '/'], ['~0', '~1'], (string) $key);
    }
}
