<?php

namespace App\Services\Integrations\Inbound;

/**
 * Condições sobre o payload, usadas no filtro geral do webhook e em cada rota condicional (switch).
 *
 * Formato: {match: "all"|"any", rules: [{path, operator, value}]}. Uma lista simples de regras equivale a "all".
 * Sem regras, a condição sempre passa.
 */
class InboundFilterEvaluator
{
    public const OPERATORS = [
        'equals' => 'é igual a',
        'not_equals' => 'é diferente de',
        'in' => 'é um destes',
        'not_in' => 'não é nenhum destes',
        'contains' => 'contém',
        'not_contains' => 'não contém',
        'starts_with' => 'começa com',
        'ends_with' => 'termina com',
        'greater_than' => 'é maior que',
        'greater_or_equal' => 'é maior ou igual a',
        'less_than' => 'é menor que',
        'less_or_equal' => 'é menor ou igual a',
        'exists' => 'está preenchido',
        'not_exists' => 'está vazio',
        'is_true' => 'é verdadeiro',
        'is_false' => 'é falso',
    ];

    /** Operadores que não usam o campo valor. */
    public const VALUELESS = ['exists', 'not_exists', 'is_true', 'is_false'];

    /** Operadores cujo valor é uma lista separada por vírgula. */
    public const LIST_OPERATORS = ['in', 'not_in'];

    public const MATCH_MODES = [
        'all' => 'Todas as condições',
        'any' => 'Qualquer condição',
    ];

    public function __construct(
        private readonly PayloadPathResolver $paths,
    ) {}

    /**
     * @param  array<mixed>|null  $condition  {match, rules} ou lista de regras
     * @param  array<mixed>  $payload
     * @return array{passes: bool, failed_rule: ?array<string, mixed>}
     */
    public function evaluate(?array $condition, array $payload): array
    {
        ['match' => $match, 'rules' => $rules] = self::normalize($condition);

        if ($rules === []) {
            return ['passes' => true, 'failed_rule' => null];
        }

        if ($match === 'any') {
            foreach ($rules as $rule) {
                if ($this->matches($rule, $payload)) {
                    return ['passes' => true, 'failed_rule' => null];
                }
            }

            return ['passes' => false, 'failed_rule' => $rules[0]];
        }

        foreach ($rules as $rule) {
            if (! $this->matches($rule, $payload)) {
                return ['passes' => false, 'failed_rule' => $rule];
            }
        }

        return ['passes' => true, 'failed_rule' => null];
    }

    /**
     * @param  array<mixed>|null  $condition
     * @return array{match: string, rules: list<array{path: string, operator: string, value: ?string}>}
     */
    public static function normalize(?array $condition): array
    {
        $condition ??= [];
        $isList = array_is_list($condition);
        $rules = $isList ? $condition : (array) ($condition['rules'] ?? []);
        $match = $isList ? 'all' : (string) ($condition['match'] ?? 'all');

        return [
            'match' => array_key_exists($match, self::MATCH_MODES) ? $match : 'all',
            'rules' => array_values(array_map(fn ($rule) => [
                'path' => trim((string) ($rule['path'] ?? '')),
                'operator' => array_key_exists((string) ($rule['operator'] ?? ''), self::OPERATORS) ? (string) $rule['operator'] : 'equals',
                'value' => in_array($rule['operator'] ?? null, self::VALUELESS, true) ? null : (isset($rule['value']) ? (string) $rule['value'] : ''),
            ], array_filter($rules, fn ($rule) => is_array($rule) && filled($rule['path'] ?? null)))),
        ];
    }

    /**
     * Texto curto da condição, para o log ("$.event é igual a order.paid").
     *
     * @param  array<string, mixed>  $rule
     */
    public static function describe(array $rule): string
    {
        $operator = (string) ($rule['operator'] ?? 'equals');

        return trim(($rule['path'] ?? '').' '.(self::OPERATORS[$operator] ?? $operator)
            .(in_array($operator, self::VALUELESS, true) ? '' : ' '.($rule['value'] ?? '')));
    }

    /**
     * @param  array<string, mixed>  $rule
     * @param  array<mixed>  $payload
     */
    private function matches(array $rule, array $payload): bool
    {
        $path = (string) ($rule['path'] ?? '');
        if ($path === '' || ! $this->paths->isValid($path)) {
            return false;
        }

        $actual = $this->paths->get($payload, $path);
        $expected = (string) ($rule['value'] ?? '');
        $actualText = match (true) {
            is_bool($actual) => $actual ? 'true' : 'false',
            is_scalar($actual) => (string) $actual,
            $actual === null => '',
            default => (string) json_encode($actual),
        };
        $isEmpty = $actual === null || $actual === '' || $actual === [];

        return match ((string) ($rule['operator'] ?? 'equals')) {
            'not_equals' => $actualText !== $expected,
            'in' => in_array($actualText, $this->list($expected), true),
            'not_in' => ! in_array($actualText, $this->list($expected), true),
            'contains' => str_contains(mb_strtolower($actualText), mb_strtolower($expected)),
            'not_contains' => ! str_contains(mb_strtolower($actualText), mb_strtolower($expected)),
            'starts_with' => str_starts_with(mb_strtolower($actualText), mb_strtolower($expected)),
            'ends_with' => str_ends_with(mb_strtolower($actualText), mb_strtolower($expected)),
            'greater_than' => $this->compare($actual, $expected) === 1,
            'greater_or_equal' => in_array($this->compare($actual, $expected), [0, 1], true),
            'less_than' => $this->compare($actual, $expected) === -1,
            'less_or_equal' => in_array($this->compare($actual, $expected), [0, -1], true),
            'exists' => ! $isEmpty,
            'not_exists' => $isEmpty,
            'is_true' => in_array(mb_strtolower($actualText), ['true', '1', 'yes', 'sim', 's'], true),
            'is_false' => $isEmpty || in_array(mb_strtolower($actualText), ['false', '0', 'no', 'nao', 'não', 'n'], true),
            default => $actualText === $expected,
        };
    }

    /**
     * @return list<string>
     */
    private function list(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn ($item) => $item !== ''));
    }

    /**
     * Compara como número quando os dois lados são numéricos; senão como data; senão não compara (null).
     */
    private function compare(mixed $actual, string $expected): ?int
    {
        if (is_numeric($actual) && is_numeric($expected)) {
            return (float) $actual <=> (float) $expected;
        }

        if (is_string($actual) && $actual !== '' && $expected !== '') {
            $left = strtotime($actual);
            $right = strtotime($expected);

            if ($left !== false && $right !== false) {
                return $left <=> $right;
            }
        }

        return null;
    }
}
