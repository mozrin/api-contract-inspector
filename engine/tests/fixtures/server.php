<?php

declare(strict_types=1);

use Opis\JsonSchema\Validator;

require __DIR__.'/../../vendor/autoload.php';

$fixture = getenv('INSPECTOR_FIXTURE');
if (!in_array($fixture, ['baseline', 'candidate'], true)) {
    http_response_code(500);
    return;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $_SERVER['REQUEST_URI'] !== '/orders') {
    http_response_code(404);
    return;
}
$document = json_decode(file_get_contents(__DIR__."/$fixture.json"), false, 48, JSON_THROW_ON_ERROR);
$schema = $document->paths->{'/orders'}->post->requestBody->content->{'application/json'}->schema;
$payload = json_decode(file_get_contents('php://input'), false, 48, JSON_THROW_ON_ERROR);
$result = (new Validator())->validate($payload, $schema);
header('Content-Type: application/json');
if ($result->isValid()) {
    http_response_code(201);
    echo '{}';
    return;
}

$error = $result->error();
while ($error->subErrors()) {
    $error = $error->subErrors()[0];
}
$path = $error->data()->fullPath();
$schema = $error->schema()->info()->data();
http_response_code(400);
echo json_encode([
    'pointer' => '/'.implode('/', $path),
    'keyword' => $error->keyword(),
    'expected' => $schema->type ?? null,
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
