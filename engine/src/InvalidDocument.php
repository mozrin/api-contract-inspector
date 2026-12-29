<?php

declare(strict_types=1);

namespace Inspector;

use InvalidArgumentException;

final class InvalidDocument extends InvalidArgumentException
{
    public function __construct(public readonly string $pointer, string $reason)
    {
        parent::__construct($reason);
    }
}
