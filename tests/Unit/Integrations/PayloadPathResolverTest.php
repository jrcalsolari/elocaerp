<?php

declare(strict_types=1);

use App\Services\Integrations\Inbound\PayloadPathResolver;

$payload = [
    'order' => ['id' => 10, 'customer' => ['name' => 'Ana']],
    'items' => [['sku' => 'A', 'qty' => 1], ['sku' => 'B', 'qty' => 2], ['qty' => 3]],
    'meta' => ['tag name' => 'vip'],
];

it('resolves paths against the payload', function (string $path, mixed $expected) use ($payload) {
    expect((new PayloadPathResolver)->get($payload, $path))->toBe($expected);
})->with([
    'nested key' => ['$.order.customer.name', 'Ana'],
    'list index' => ['$.items[1].sku', 'B'],
    'wildcard skips missing keys' => ['$.items[*].sku', ['A', 'B']],
    'quoted key with space' => ["\$.meta['tag name']", 'vip'],
    'missing path' => ['$.order.missing', null],
    'root' => ['$', $payload],
]);

it('rejects malformed paths', function (string $path) {
    expect((new PayloadPathResolver)->isValid($path))->toBeFalse();
})->with(['$.items[', '$.items[abc]', '$x', '']);
