<?php

namespace App\Support\Expressions;

/**
 * Avaliador de fórmulas aritméticas seguras (sem eval) usado pelos simuladores do copiloto.
 *
 * Gramática: números, variáveis declaradas, + - * / ( ), comparações (> >= < <= == !=) e as funções
 * min, max, abs, round(x[, casas]), pow(base, expoente) e if(condição, então, senão). A mesma gramática é implementada em
 * resources/js/utils/safeExpression.js — os dois lados são cobertos pela mesma tabela de casos.
 */
final class SafeExpression
{
    private const MAX_LENGTH = 500;

    private const FUNCTIONS = ['min' => [1, 8], 'max' => [1, 8], 'abs' => [1, 1], 'round' => [1, 2], 'pow' => [2, 2], 'if' => [3, 3]];

    /** @var list<array{type: string, value: string}> */
    private array $tokens = [];

    private int $position = 0;

    private function __construct(private readonly string $source) {}

    /**
     * Valida a fórmula e garante que só usa as variáveis permitidas.
     *
     * @param  list<string>  $allowedVariables
     *
     * @throws SafeExpressionException
     */
    public static function validate(string $expression, array $allowedVariables): void
    {
        $unknown = array_diff(self::variables($expression), $allowedVariables);

        if ($unknown !== []) {
            throw new SafeExpressionException('Variável não declarada: '.implode(', ', $unknown));
        }
    }

    /**
     * @return list<string>
     *
     * @throws SafeExpressionException
     */
    public static function variables(string $expression): array
    {
        $variables = [];
        self::collectVariables(self::parse($expression), $variables);

        return array_values(array_unique($variables));
    }

    /**
     * Avalia a fórmula. Divisão por zero ou valor ausente resulta em null (indicador "—" na tela).
     *
     * @param  array<string, int|float|null>  $variables
     *
     * @throws SafeExpressionException
     */
    public static function evaluate(string $expression, array $variables): ?float
    {
        $result = self::evaluateNode(self::parse($expression), $variables);

        return $result === null || is_nan($result) || is_infinite($result) ? null : $result;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws SafeExpressionException
     */
    public static function parse(string $expression): array
    {
        if (strlen($expression) > self::MAX_LENGTH) {
            throw new SafeExpressionException('Fórmula longa demais.');
        }

        $parser = new self($expression);
        $parser->tokens = $parser->tokenize();
        $node = $parser->parseComparison();

        if ($parser->position < count($parser->tokens)) {
            throw new SafeExpressionException('Símbolo inesperado: '.$parser->tokens[$parser->position]['value']);
        }

        return $node;
    }

    /**
     * @return list<array{type: string, value: string}>
     */
    private function tokenize(): array
    {
        $tokens = [];
        $length = strlen($this->source);
        $index = 0;

        while ($index < $length) {
            $char = $this->source[$index];

            if (ctype_space($char)) {
                $index++;

                continue;
            }

            if (preg_match('/\G(\d+(?:\.\d+)?)/', $this->source, $match, 0, $index)) {
                $tokens[] = ['type' => 'number', 'value' => $match[1]];
                $index += strlen($match[1]);

                continue;
            }

            if (preg_match('/\G([a-z_][a-z0-9_]*)/', $this->source, $match, 0, $index)) {
                $tokens[] = ['type' => 'identifier', 'value' => $match[1]];
                $index += strlen($match[1]);

                continue;
            }

            if (preg_match('/\G(>=|<=|==|!=|[+\-*\/(),<>])/', $this->source, $match, 0, $index)) {
                $tokens[] = ['type' => 'operator', 'value' => $match[1]];
                $index += strlen($match[1]);

                continue;
            }

            throw new SafeExpressionException("Caractere não permitido: {$char}");
        }

        return $tokens;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseComparison(): array
    {
        $left = $this->parseAdditive();

        if ($this->peekOperator(['>', '>=', '<', '<=', '==', '!='])) {
            $operator = $this->tokens[$this->position++]['value'];

            return ['type' => 'binary', 'operator' => $operator, 'left' => $left, 'right' => $this->parseAdditive()];
        }

        return $left;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseAdditive(): array
    {
        $node = $this->parseMultiplicative();

        while ($this->peekOperator(['+', '-'])) {
            $operator = $this->tokens[$this->position++]['value'];
            $node = ['type' => 'binary', 'operator' => $operator, 'left' => $node, 'right' => $this->parseMultiplicative()];
        }

        return $node;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseMultiplicative(): array
    {
        $node = $this->parseUnary();

        while ($this->peekOperator(['*', '/'])) {
            $operator = $this->tokens[$this->position++]['value'];
            $node = ['type' => 'binary', 'operator' => $operator, 'left' => $node, 'right' => $this->parseUnary()];
        }

        return $node;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseUnary(): array
    {
        if ($this->peekOperator(['-', '+'])) {
            $operator = $this->tokens[$this->position++]['value'];
            $operand = $this->parseUnary();

            return $operator === '-' ? ['type' => 'negate', 'operand' => $operand] : $operand;
        }

        return $this->parsePrimary();
    }

    /**
     * @return array<string, mixed>
     */
    private function parsePrimary(): array
    {
        $token = $this->tokens[$this->position] ?? null;

        if ($token === null) {
            throw new SafeExpressionException('Fórmula incompleta.');
        }

        $this->position++;

        if ($token['type'] === 'number') {
            return ['type' => 'number', 'value' => (float) $token['value']];
        }

        if ($token['type'] === 'identifier') {
            if ($this->peekOperator(['('])) {
                return $this->parseCall($token['value']);
            }

            return ['type' => 'variable', 'name' => $token['value']];
        }

        if ($token['value'] === '(') {
            $node = $this->parseComparison();
            $this->expectOperator(')');

            return $node;
        }

        throw new SafeExpressionException("Símbolo inesperado: {$token['value']}");
    }

    /**
     * @return array<string, mixed>
     */
    private function parseCall(string $name): array
    {
        if (! isset(self::FUNCTIONS[$name])) {
            throw new SafeExpressionException("Função não permitida: {$name}");
        }

        $this->expectOperator('(');
        $arguments = [];

        if (! $this->peekOperator([')'])) {
            do {
                $arguments[] = $this->parseComparison();
            } while ($this->consumeOperator(','));
        }

        $this->expectOperator(')');
        [$min, $max] = self::FUNCTIONS[$name];

        if (count($arguments) < $min || count($arguments) > $max) {
            throw new SafeExpressionException("Quantidade de argumentos inválida em {$name}.");
        }

        return ['type' => 'call', 'name' => $name, 'arguments' => $arguments];
    }

    /**
     * @param  list<string>  $operators
     */
    private function peekOperator(array $operators): bool
    {
        $token = $this->tokens[$this->position] ?? null;

        return $token !== null && $token['type'] === 'operator' && in_array($token['value'], $operators, true);
    }

    private function consumeOperator(string $operator): bool
    {
        if ($this->peekOperator([$operator])) {
            $this->position++;

            return true;
        }

        return false;
    }

    private function expectOperator(string $operator): void
    {
        if (! $this->consumeOperator($operator)) {
            throw new SafeExpressionException("Esperado \"{$operator}\".");
        }
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  list<string>  $variables
     */
    private static function collectVariables(array $node, array &$variables): void
    {
        match ($node['type']) {
            'variable' => $variables[] = $node['name'],
            'negate' => self::collectVariables($node['operand'], $variables),
            'binary' => [self::collectVariables($node['left'], $variables), self::collectVariables($node['right'], $variables)],
            'call' => array_map(fn (array $argument) => self::collectVariables($argument, $variables), $node['arguments']),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, int|float|null>  $variables
     */
    private static function evaluateNode(array $node, array $variables): ?float
    {
        switch ($node['type']) {
            case 'number':
                return $node['value'];
            case 'variable':
                $value = $variables[$node['name']] ?? null;

                return is_numeric($value) ? (float) $value : null;
            case 'negate':
                $operand = self::evaluateNode($node['operand'], $variables);

                return $operand === null ? null : -$operand;
            case 'binary':
                return self::evaluateBinary($node, $variables);
            case 'call':
                return self::evaluateCall($node, $variables);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, int|float|null>  $variables
     */
    private static function evaluateBinary(array $node, array $variables): ?float
    {
        $left = self::evaluateNode($node['left'], $variables);
        $right = self::evaluateNode($node['right'], $variables);

        if ($left === null || $right === null) {
            return null;
        }

        return match ($node['operator']) {
            '+' => $left + $right,
            '-' => $left - $right,
            '*' => $left * $right,
            '/' => $right == 0.0 ? null : $left / $right,
            '>' => (float) ($left > $right),
            '>=' => (float) ($left >= $right),
            '<' => (float) ($left < $right),
            '<=' => (float) ($left <= $right),
            '==' => (float) (abs($left - $right) < 1e-9),
            '!=' => (float) (abs($left - $right) >= 1e-9),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, int|float|null>  $variables
     */
    private static function evaluateCall(array $node, array $variables): ?float
    {
        if ($node['name'] === 'if') {
            $condition = self::evaluateNode($node['arguments'][0], $variables);

            if ($condition === null) {
                return null;
            }

            return self::evaluateNode($node['arguments'][$condition != 0.0 ? 1 : 2], $variables);
        }

        $values = array_map(fn (array $argument) => self::evaluateNode($argument, $variables), $node['arguments']);

        if (in_array(null, $values, true)) {
            return null;
        }

        return match ($node['name']) {
            'min' => min($values),
            'max' => max($values),
            'abs' => abs($values[0]),
            'round' => round($values[0], (int) ($values[1] ?? 0)),
            'pow' => abs($values[1]) > 1000 ? null : $values[0] ** $values[1],
            default => null,
        };
    }
}
