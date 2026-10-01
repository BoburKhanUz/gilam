<?php

/**
 * One API request in its own PHP process, for IdempotencyConcurrencyTest
 * (Phase 15, QF2). Argument: JSON {method, uri, token, key, body, at}. The
 * process boots the application, waits until `at` (unix time, seconds) so
 * every process fires together, sends the request through the HTTP kernel
 * and prints {status, replayed, body}.
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/../../vendor/autoload.php';

$spec = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$request = Request::create($spec['uri'], $spec['method'], server: [
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer '.$spec['token'],
    'HTTP_IDEMPOTENCY_KEY' => $spec['key'],
], content: json_encode($spec['body'], JSON_THROW_ON_ERROR));

while (microtime(true) < $spec['at']) {
    usleep(1000);
}

$response = $kernel->handle($request);
echo json_encode([
    'status' => $response->getStatusCode(),
    'replayed' => $response->headers->get('Idempotent-Replayed') === 'true',
    'body' => $response->getContent(),
], JSON_THROW_ON_ERROR);
$kernel->terminate($request, $response);
