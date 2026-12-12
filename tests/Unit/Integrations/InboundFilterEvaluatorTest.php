<?php

declare(strict_types=1);

use App\Services\Integrations\Inbound\InboundFilterEvaluator;
use App\Services\Integrations\Inbound\PayloadPathResolver;

$payload = [
    'event_name' => 'order.paid',
    'total' => 150.5,
    'paid_at' => '2026-12-01',
    'is_test' => false,
    'tags' => [],
];

it('evaluates each operator against the payload', function (string $operator, ?string $value, bool $expected) use ($payload) {
    $path = match (true) {
        in_array($operator, ['greater_than', 'greater_or_equal', 'less_than', 'less_or_equal'], true) && str_contains((string) $value, '-') => '$.paid_at',
        in_array($operator, ['greater_than', 'greater_or_equal', 'less_than', 'less_or_equal'], true) => '$.total',
        in_array($operator, ['is_true', 'is_false'], true) => '$.is_test',
        $operator === 'not_exists' => '$.tags',
        default => '$.event_name',
    };

    $result = (new InboundFilterEvaluator(new PayloadPathResolver))
        ->evaluate(['rules' => [['path' => $path, 'operator' => $operator, 'value' => $value]]], $payload);

    expect($result['passes'])->toBe($expected);
})->with([
    'equals' => ['equals', 'order.paid', true],
    'not equals' => ['not_equals', 'order.paid', false],
    'in list' => ['in', 'order.created, order.paid', true],
    'not in list' => ['not_in', 'order.created, order.paid', false],
    'contains ignoring case' => ['contains', 'PAID', true],
    'not contains' => ['not_contains', 'refund', true],
    'starts with' => ['starts_with', 'order.', true],
    'ends with' => ['ends_with', '.created', false],
    'greater than number' => ['greater_than', '100', true],
    'less or equal number' => ['less_or_equal', '150.5', true],
    'less than date' => ['less_than', '2026-11-30', false],
    'is false' => ['is_false', null, true],
    'is true' => ['is_true', null, false],
    'empty list counts as empty' => ['not_exists', null, true],
]);

it('passes on any rule in any mode and needs all rules in all mode', function () use ($payload) {
    $evaluator = new InboundFilterEvaluator(new PayloadPathResolver);
    $rules = [
        ['path' => '$.event_name', 'operator' => 'equals', 'value' => 'order.created'],
        ['path' => '$.event_name', 'operator' => 'equals', 'value' => 'order.paid'],
    ];

    expect($evaluator->evaluate(['match' => 'any', 'rules' => $rules], $payload)['passes'])->toBeTrue()
        ->and($evaluator->evaluate(['match' => 'all', 'rules' => $rules], $payload)['passes'])->toBeFalse()
        ->and($evaluator->evaluate($rules, $payload)['failed_rule']['value'])->toBe('order.created')
        ->and($evaluator->evaluate(null, $payload)['passes'])->toBeTrue();
});
