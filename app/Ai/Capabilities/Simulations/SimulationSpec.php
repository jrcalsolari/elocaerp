<?php

namespace App\Ai\Capabilities\Simulations;

use App\Support\Expressions\SafeExpression;

/**
 * Definição validada de um simulador: baseline (dados reais), inputs (controles) e outputs (fórmulas).
 */
final class SimulationSpec
{
    public const FORMATS = ['currency', 'percent', 'number', 'integer'];

    /**
     * @param  array<string, float>  $baseline
     * @param  array<string, string>  $baselineLabels
     * @param  list<array{key: string, label: string, format: string, min: float, max: float, step: float, default: float}>  $inputs
     * @param  list<array{key: string, label: string, format: string, current: string|null, simulated: string, better: string}>  $outputs
     * @param  list<string>  $premises
     * @param  list<array{entity_type: string, id: string}>  $records
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly array $baseline,
        public readonly array $baselineLabels,
        public readonly array $inputs,
        public readonly array $outputs,
        public readonly array $premises = [],
        public readonly array $records = [],
    ) {
        $variables = [...array_keys($baseline), ...array_column($inputs, 'key')];

        foreach ($outputs as $output) {
            SafeExpression::validate($output['simulated'], $variables);

            if ($output['current'] !== null) {
                SafeExpression::validate($output['current'], $variables);
            }
        }
    }

    /**
     * @return array<string, float>
     */
    public function defaultValues(): array
    {
        return [...$this->baseline, ...array_column($this->inputs, 'default', 'key')];
    }

    /**
     * Bloco "simulator" pronto para o painel, com o cenário inicial já calculado no servidor.
     *
     * @return array<string, mixed>
     */
    public function toBlock(): array
    {
        $values = $this->defaultValues();

        return [
            'type' => 'simulator',
            'simulation_key' => $this->key,
            'title' => $this->title,
            'baseline' => array_map(fn ($value) => round($value, 4), $this->baseline),
            'baseline_labels' => $this->baselineLabels,
            'inputs' => $this->inputs,
            'outputs' => array_map(fn (array $output) => [
                ...$output,
                'initial_current' => $output['current'] !== null ? self::rounded(SafeExpression::evaluate($output['current'], $values)) : null,
                'initial_simulated' => self::rounded(SafeExpression::evaluate($output['simulated'], $values)),
            ], $this->outputs),
            'premises' => $this->premises,
        ];
    }

    private static function rounded(?float $value): ?float
    {
        return $value === null ? null : round($value, 4);
    }

    /**
     * @return array{key: string, label: string, format: string, min: float, max: float, step: float, default: float}
     */
    public static function input(string $key, string $label, string $format, float $min, float $max, float $step, float $default): array
    {
        return ['key' => $key, 'label' => $label, 'format' => $format, 'min' => $min, 'max' => $max, 'step' => $step, 'default' => max($min, min($max, $default))];
    }

    /**
     * @return array{key: string, label: string, format: string, current: string|null, simulated: string, better: string}
     */
    public static function output(string $key, string $label, string $format, ?string $current, string $simulated, string $better = 'higher'): array
    {
        return ['key' => $key, 'label' => $label, 'format' => $format, 'current' => $current, 'simulated' => $simulated, 'better' => $better];
    }
}
