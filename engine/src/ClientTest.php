<?php

declare(strict_types=1);

namespace Inspector;

final class ClientTest
{
    public static function generate(array $finding): ?string
    {
        if ($finding['rule'] !== 'request.property-narrowed' || $finding['operation'] !== 'POST /orders'
            || ($finding['example']->priority ?? null) !== 'high'
            || ($finding['candidate']['value']->type ?? null) !== 'integer') {
            return null;
        }
        $template = file_get_contents(__DIR__.'/../resources/client.php.txt');
        return str_replace('__REQUEST__', var_export(json_encode($finding['example'], JSON_THROW_ON_ERROR), true), $template);
    }
}
