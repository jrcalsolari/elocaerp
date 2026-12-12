<?php

declare(strict_types=1);

namespace App\Ai\Tools\AutomationStudio;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\AgentAutonomy;
use App\Support\Automation\AutomationTriggerEventCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetAutomationStudioSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Contrato para criar cargo e fluxo: autonomias, formato de horário e exemplos de eventos. Leia antes de criar.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('automation.agents.view')) {
            return $error;
        }

        $samples = [];
        foreach (AutomationTriggerEventCatalog::groups() as $group) {
            $first = $group['events'][0] ?? null;
            if (is_array($first)) {
                $samples[] = ['group' => $group['title'], 'value' => $first['value'], 'label' => $first['label']];
            }
        }

        return $this->json([
            'autonomy' => array_map(
                fn (AgentAutonomy $autonomy): array => ['value' => $autonomy->value, 'label' => $autonomy->label()],
                AgentAutonomy::cases(),
            ),
            'trigger' => [
                'daily_at' => 'HH:MM. Um disparo por dia. Ex.: 06:30. Não invente semanal junto.',
                'poll_minutes' => 'Varredura repetida, de 1 a 1440.',
                'events' => 'Lista de chaves do catálogo. Evento desconhecido é rejeitado.',
                'weekly_days' => '1=segunda … 7=domingo, junto com weekly_time HH:MM.',
                'cron' => '5 campos. Só quando o usuário pedir cron.',
            ],
            'rules' => [
                'Cargo e fluxo nascem desligados, salvo pedido explícito para ligar o fluxo.',
                'Crie o cargo primeiro e use o agent_id devolvido no fluxo.',
                'Não altere cargo de catálogo; crie um cargo personalizado.',
                'Instruções do cargo descrevem o que fazer, o que não fazer e de onde tirar os dados.',
            ],
            'event_samples' => $samples,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
