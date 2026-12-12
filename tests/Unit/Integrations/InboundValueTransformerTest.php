<?php

declare(strict_types=1);

use App\Ai\Support\ErpDataQuery\ErpDataQueryCatalog;
use App\Services\Integrations\Inbound\Exceptions\InboundTransformException;
use App\Services\Integrations\Inbound\InboundMappingContext;
use App\Services\Integrations\Inbound\InboundValueTransformer;
use App\Services\Integrations\Inbound\PayloadPathResolver;

function transformValue(mixed $value, array $steps, array $payload = []): mixed
{
    $transformer = new InboundValueTransformer(new PayloadPathResolver, new ErpDataQueryCatalog);

    return $transformer->apply($value, $steps, new InboundMappingContext($payload, 'loja'));
}

it('applies text, number and date conversions', function (mixed $value, array $steps, mixed $expected) {
    expect(transformValue($value, $steps))->toBe($expected);
})->with([
    'digits only' => ['529.982.247-25', [['fn' => 'digits_only']], '52998224725'],
    'trim then upper' => ['  sp ', [['fn' => 'trim'], ['fn' => 'upper']], 'SP'],
    'brazilian number' => ['1.234,50', [['fn' => 'number']], 1234.5],
    'us number' => ['1,234.50', [['fn' => 'number', 'decimal' => '.']], 1234.5],
    'cents' => [12990, [['fn' => 'cents_to_decimal']], 129.9],
    'brazilian date' => ['25/12/2026', [['fn' => 'date', 'format' => 'd/m/Y']], '2026-12-25'],
    'iso datetime' => ['2026-12-25T10:00:00Z', [['fn' => 'date']], '2026-12-25'],
    'boolean yes' => ['Sim', [['fn' => 'boolean']], true],
    'default on blank' => ['', [['fn' => 'default', 'value' => 'n/d']], 'n/d'],
    'value map' => ['paid', [['fn' => 'value_map', 'map' => [['from' => 'paid', 'to' => 'approved']]]], 'approved'],
    'value map keeps unknown' => ['refunded', [['fn' => 'value_map', 'map' => ['paid' => 'approved']]], 'refunded'],
    'truncate' => ['abcdef', [['fn' => 'truncate', 'length' => 3]], 'abc'],
]);

it('builds text from a template using the payload', function () {
    expect(transformValue(null, [['fn' => 'template', 'template' => '{$.first} {$.last} #{$root.id}']], ['first' => 'Ana', 'last' => 'Souza', 'id' => 7]))
        ->toBe('Ana Souza #7');
});

it('refuses values it cannot convert', function (mixed $value, array $steps) {
    expect(fn () => transformValue($value, $steps))->toThrow(InboundTransformException::class);
})->with([
    'not a number' => ['abc', [['fn' => 'number']]],
    'wrong date format' => ['2026-13-45', [['fn' => 'date', 'format' => 'd/m/Y']]],
    'value map strict' => ['x', [['fn' => 'value_map', 'map' => ['a' => 'b'], 'fallback' => 'error']]],
]);
