<?php

use App\Support\Expressions\SafeExpression;
use App\Support\Expressions\SafeExpressionException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

function safeExpressionCases(): array
{
    return json_decode(file_get_contents(base_path('tests/fixtures/safe-expression/cases.json')), true, flags: JSON_THROW_ON_ERROR);
}

test('avalia as fórmulas válidas da tabela compartilhada', function () {
    foreach (safeExpressionCases()['valid'] as $case) {
        $result = SafeExpression::evaluate($case['expression'], $case['variables']);

        if ($case['expected'] === null) {
            expect($result)->toBeNull($case['expression']);
        } else {
            expect($result)->toEqualWithDelta((float) $case['expected'], 1e-9, $case['expression']);
        }
    }
});

test('recusa fórmulas inválidas ou perigosas', function () {
    foreach (safeExpressionCases()['invalid'] as $expression) {
        expect(fn () => SafeExpression::parse($expression))
            ->toThrow(SafeExpressionException::class);
    }
});

test('valida variáveis declaradas', function () {
    SafeExpression::validate('revenue - cost', ['revenue', 'cost']);

    expect(fn () => SafeExpression::validate('revenue - tax', ['revenue']))
        ->toThrow(SafeExpressionException::class, 'tax');
});

test('o avaliador JavaScript dá o mesmo resultado que o PHP', function () {
    $node = (new ExecutableFinder)->find('node');

    if ($node === null) {
        $this->markTestSkipped('Node indisponível.');
    }

    $script = <<<'JS'
import { readFileSync } from 'node:fs';
const { evaluateExpression, parseExpression } = await import(process.argv[1]);
const cases = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const valid = cases.valid.map((c) => evaluateExpression(c.expression, c.variables));
const invalid = cases.invalid.map((expression) => { try { parseExpression(expression); return false; } catch { return true; } });
process.stdout.write(JSON.stringify({ valid, invalid }));
JS;

    $process = new Process([
        $node, '--input-type=module', '-e', $script,
        'file://'.resource_path('js/utils/safeExpression.js'),
        base_path('tests/fixtures/safe-expression/cases.json'),
    ]);
    $process->mustRun();

    $output = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    $cases = safeExpressionCases();

    foreach ($cases['valid'] as $index => $case) {
        $php = SafeExpression::evaluate($case['expression'], $case['variables']);
        $js = $output['valid'][$index];

        expect($js === null ? null : (float) $js)->toEqualWithDelta($php, 1e-9, $case['expression']);
    }

    expect($output['invalid'])->each->toBeTrue();
});
