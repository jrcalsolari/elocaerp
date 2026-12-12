<?php

namespace App\Ai\Tools\Automation;

use App\Ai\Capabilities\Audit\AuditCheck;
use App\Ai\Capabilities\Audit\AuditCheckRegistry;
use App\Ai\Capabilities\Audit\ProbeAuditCheck;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeRegistry;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;
use Throwable;

/**
 * Deixa os agentes da Central rodarem as mesmas verificações determinísticas dos copilotos (probes e regras
 * de auditoria), pelo identificador da regra. Somente leitura, com as permissões e filiais de quem executa.
 * Quando a execução nasce de um evento, a verificação fica restrita ao registro do evento.
 */
class RunMonitoringChecksTool implements Tool
{
    use AuthorizesErpTool;

    private const MAX_REFS = 10;

    public function __construct(
        private readonly ProbeRegistry $probes,
        private readonly AuditCheckRegistry $checks,
        private readonly ?CommercialDocument $document = null,
        private readonly ?FinancialTitle $financialTitle = null,
        private readonly ?FiscalDocument $fiscalDocument = null,
    ) {}

    public function description(): Stringable|string
    {
        return 'Roda verificações determinísticas do ERP pelo identificador (check_refs: probe_ref ou chave de auditoria, ex.: '
            .'commercial.rental_adjustment_due, commercial.uncharged_contract_penalties, financial.overdue_titles). Devolve status, resumo, '
            .'quantidade, valor com classificação e registros — use esses números, nunca estime. Sem check_refs, lista as verificações disponíveis.';
    }

    public function handle(Request $request): Stringable|string
    {
        $refs = array_slice(array_values(array_unique(array_filter(array_map('strval', (array) ($request['check_refs'] ?? []))))), 0, self::MAX_REFS);

        if ($refs === []) {
            return $this->json(['available' => $this->catalog()]);
        }

        $scope = $this->scope();
        $results = [];

        foreach ($refs as $ref) {
            $results[] = $this->runOne($ref, $scope);
        }

        return $this->json([
            'scope' => $scope->record !== null
                ? "registro do evento ({$scope->record['entity_type']}) nas verificações que filtram por esse tipo de registro; as demais olham a empresa inteira que o executor pode ver"
                : 'empresa inteira que o executor pode ver',
            'results' => $results,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'check_refs' => $schema->array()->items($schema->string())->description('Identificadores das verificações (probe_ref ou check_ref). Vazio = listar o catálogo.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function runOne(string $ref, CapabilityScope $scope): array
    {
        $check = $this->probes->find($ref) ?? $this->ownCheck($ref);

        if ($check === null) {
            return ['check_ref' => $ref, 'status' => 'unknown', 'summary' => 'Verificação inexistente; chame sem check_refs para ver o catálogo.'];
        }

        if (! $this->user()->can($check->permission())) {
            return ['check_ref' => $ref, 'status' => 'skipped_without_permission', 'summary' => "Sem permissão para {$check->label()}."];
        }

        try {
            return $check->run($scope)->toArray();
        } catch (Throwable $exception) {
            report($exception);

            return ['check_ref' => $ref, 'status' => 'failed', 'summary' => "Não foi possível rodar {$check->label()} agora."];
        }
    }

    /**
     * Regras próprias da auditoria (as que embrulham probes já são achadas pelo ProbeRegistry).
     */
    private function ownCheck(string $ref): ?AuditCheck
    {
        $check = $this->checks->find($ref);

        return $check instanceof ProbeAuditCheck ? null : $check;
    }

    /**
     * @return list<array{check_ref: string, label: string}>
     */
    private function catalog(): array
    {
        $user = $this->user();
        $entries = array_map(
            fn (CapabilityProbe $probe) => ['check_ref' => $probe->key(), 'label' => $probe->label(), 'permission' => $probe->permission()],
            $this->probes->all(),
        );

        foreach ($this->checks->all() as $check) {
            if (! $check instanceof ProbeAuditCheck) {
                $entries[] = ['check_ref' => $check->key(), 'label' => $check->label(), 'permission' => $check->permission()];
            }
        }

        return array_values(array_map(
            fn (array $entry) => ['check_ref' => $entry['check_ref'], 'label' => $entry['label']],
            array_filter($entries, fn (array $entry) => $user->can($entry['permission'])),
        ));
    }

    private function scope(): CapabilityScope
    {
        $record = match (true) {
            $this->document !== null => ['entity_type' => 'commercial_document', 'id' => (string) $this->document->id],
            $this->financialTitle !== null => ['entity_type' => 'financial_title', 'id' => (string) $this->financialTitle->id],
            $this->fiscalDocument !== null => ['entity_type' => 'fiscal_document', 'id' => (string) $this->fiscalDocument->id],
            default => null,
        };

        return new CapabilityScope(agentKey: 'automation', domain: CapabilityScope::DOMAIN_OVERVIEW, record: $record, route: 'automation.agent');
    }
}
