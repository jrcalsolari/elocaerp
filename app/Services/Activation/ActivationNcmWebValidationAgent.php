<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Ai\Agents\ActivationNcmValidationAgent;
use App\Ai\Usage\AiUsageContext;
use App\Enums\AiUsageSource;
use Illuminate\Support\Facades\Log;

/**
 * Pesquisa web para NCM inválidos — desligada em testes.
 */
final class ActivationNcmWebValidationAgent
{
    private bool $suspended = false;

    /**
     * @param  array{code: string, sample_descriptions?: list<string>}  $row
     * @return array{suggested_code?: string, evidence?: string}|null
     */
    public function suggestReplacement(array $row): ?array
    {
        if ($this->suspended || app()->runningUnitTests()) {
            return null;
        }

        $code = (string) ($row['code'] ?? '');

        if ($code === '') {
            return null;
        }

        $descriptions = $row['sample_descriptions'] ?? [];
        $descBlock = $descriptions !== []
            ? 'Descrições no XML: '.implode('; ', array_slice($descriptions, 0, 3))
            : 'Sem descrição no XML.';

        $prompt = <<<TEXT
NCM informado: {$code}
{$descBlock}

O código não consta no catálogo central do ERP. Pesquise e sugira o NCM oficial mais provável (8 dígitos).
TEXT;

        try {
            $agent = ActivationNcmValidationAgent::make();
            $response = AiUsageContext::scope([
                'source' => AiUsageSource::Activation,
                'screen_key' => 'activation.ncm-validation',
                'ncm' => $code,
            ], fn () => $agent->prompt(
                $prompt,
                provider: config('ai_assistant.provider'),
                model: config('ai_assistant.model'),
                timeout: min((int) config('ai_assistant.timeout', 120), 45),
            ));

            $text = trim((string) ($response->text ?? ''));

            if ($text === '') {
                return null;
            }

            $text = preg_replace('/^```json\s*/', '', $text) ?? $text;
            $text = preg_replace('/\s*```$/', '', $text) ?? $text;

            $decoded = json_decode($text, true);

            if (! is_array($decoded)) {
                return null;
            }

            $suggested = isset($decoded['suggested_code'])
                ? preg_replace('/\D/', '', (string) $decoded['suggested_code'])
                : null;

            if (! is_string($suggested) || strlen($suggested) !== 8) {
                return null;
            }

            $evidence = isset($decoded['evidence']) ? trim((string) $decoded['evidence']) : null;

            return array_filter([
                'suggested_code' => $suggested,
                'evidence' => $evidence,
            ], static fn ($value) => $value !== null && $value !== '');
        } catch (\Throwable $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'rate limited')) {
                $this->suspended = true;
                Log::warning('activation.ncm.web_lookup_suspended', [
                    'code' => $code,
                    'message' => 'Pesquisa web de NCM suspensa neste lote após limite do provedor. Os demais usam o catálogo.',
                ]);
            }

            Log::warning('activation.ncm.web_agent_failed', [
                'code' => $code,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }
    }
}
