<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Ai\Agents\ActivationCompanyContextAgent;
use App\Ai\Usage\AiUsageContext;
use App\Enums\AiUsageSource;
use App\Models\ActivationProject;

final class ActivationCompanyContextAgentRunner
{
    /**
     * @param  array<string, mixed>  $report
     */
    public function run(ActivationProject $project, array $report, string $deterministicBaseline): string
    {
        try {
            $critical = array_slice(is_array($report['findings'] ?? null) ? $report['findings'] : [], 0, 5);
            $payload = json_encode([
                'project' => (string) $project->id,
                'company_profile' => $report['company_profile'] ?? [],
                'strategic_insights' => $report['strategic_insights'] ?? [],
                'critical_findings' => $critical,
                'baseline' => $deterministicBaseline,
            ], JSON_UNESCAPED_UNICODE) ?: '{}';

            $agent = ActivationCompanyContextAgent::make();
            $response = AiUsageContext::scope([
                'source' => AiUsageSource::Activation,
                'screen_key' => 'activation.company-context',
                'activation_project_id' => (string) $project->id,
            ], fn () => $agent->prompt(
                $payload,
                provider: config('ai_assistant.provider'),
                model: config('ai_assistant.model'),
                timeout: min((int) config('ai_assistant.timeout', 120), 60),
            ));

            $text = trim((string) $response->text);

            return $text;
        } catch (\Throwable) {
            return '';
        }
    }
}
