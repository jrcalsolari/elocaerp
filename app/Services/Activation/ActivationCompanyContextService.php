<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationProject;
use Illuminate\Support\Facades\Cache;

final class ActivationCompanyContextService
{
    public function __construct(
        private readonly ActivationCompanyContextAgentRunner $agentRunner,
    ) {}

    /**
     * @param  array<string, mixed>  $report
     * @return array{text: string, source: string, generated_at: string}
     */
    public function build(ActivationProject $project, array $report): array
    {
        $profile = is_array($report['company_profile'] ?? null) ? $report['company_profile'] : [];
        $strategic = is_array($report['strategic_insights'] ?? null) ? $report['strategic_insights'] : [];
        $passivo = is_array($report['passivo_dashboard'] ?? null) ? $report['passivo_dashboard'] : [];

        $deterministic = $this->deterministicNarrative($profile, $strategic, $passivo);

        if (app()->runningUnitTests()) {
            return [
                'text' => $deterministic,
                'source' => 'deterministic',
                'generated_at' => now()->toIso8601String(),
            ];
        }

        $cacheKey = 'activation_company_context:'.(string) $project->id.':'.md5($deterministic);

        return Cache::remember($cacheKey, now()->addDays(7), function () use ($project, $report, $deterministic): array {
            $agentText = $this->agentRunner->run($project, $report, $deterministic);

            return [
                'text' => $agentText !== '' ? $agentText : $deterministic,
                'source' => $agentText !== '' ? 'agent' : 'deterministic',
                'generated_at' => now()->toIso8601String(),
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $profile
     * @param  array<string, mixed>  $strategic
     * @param  array<string, mixed>  $passivo
     */
    private function deterministicNarrative(array $profile, array $strategic, array $passivo): string
    {
        $regime = $profile['regime_summary'] ?? [];
        $regimeParts = [];
        foreach ($regime as $label => $count) {
            $regimeParts[] = "{$label}: {$count} nota(s)";
        }

        $hint = (string) ($strategic['narrative_hint'] ?? '');
        $passivoValor = (string) ($passivo['passivo_sombra'] ?? '0.00');
        $varejo = ($profile['indicators']['strong_retail'] ?? false) ? 'Forte presença de NFC-e (varejo).' : '';

        $lines = array_filter([
            'Leitura para o dono (base: CRT observado no XML, não só cadastro ERP).',
            $regimeParts !== [] ? 'Regime observado: '.implode('; ', $regimeParts).'.' : null,
            $varejo !== '' ? $varejo : null,
            $hint !== '' ? $hint : null,
            bccomp($passivoValor, '0', 2) > 0
                ? "Passivo sombra estimado (ICMS XML × motor): R$ {$passivoValor}."
                : null,
        ]);

        return implode("\n", $lines);
    }
}
