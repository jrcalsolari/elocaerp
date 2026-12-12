<?php

namespace App\Services\Ai;

use App\Ai\Support\ScreenAgentRegistry;
use App\Models\FiscalDocument;
use App\Models\User;
use App\Services\Fiscal\FiscalRejectionContextBuilder;
use Illuminate\Support\Str;

class FiscalRejectionBootstrapService
{
    /** @var list<string> */
    private const AGENT_KEYS = [
        'fiscal-nfe-rejection',
        'partners',
        'branches',
        'products',
        'tax-groups',
        'ncms',
        'operation-natures',
        'interstate-rates',
    ];

    /** @var array<string, string> */
    private const CORRECTION_PERMISSIONS = [
        'update_partner' => 'partners.update',
        'update_branch' => 'branches.update',
        'update_product' => 'products.update',
        'update_tax_group_rules' => 'fiscal.tax_groups.update',
        'update_ncm' => 'fiscal.ncms.update',
        'update_operation_nature' => 'fiscal.operation_natures.update',
        'update_interstate_rate' => 'fiscal.interstate_rates.update',
        'propose_retransmit_fiscal_document' => 'fiscal.documents.emit',
    ];

    public function __construct(
        private readonly FiscalRejectionContextBuilder $contextBuilder,
        private readonly ScreenAgentRegistry $agentRegistry,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function bootstrap(User $user, string $fiscalDocumentId): array
    {
        if (! Str::isUuid($fiscalDocumentId)) {
            abort(422, 'Documento fiscal inválido.');
        }

        $document = FiscalDocument::query()->findOrFail($fiscalDocumentId);

        $status = $document->status instanceof \BackedEnum ? $document->status->value : (string) $document->status;

        if ($status !== 'rejected') {
            abort(422, 'Assistente disponível apenas para documentos rejeitados.');
        }

        $snapshot = $this->contextBuilder->build($document);

        return [
            'enabled' => (bool) config('ai_assistant.fiscal_rejection_enabled', true),
            'rejection' => [
                'status_code' => $document->status_code,
                'status_message' => $document->status_message,
                'detail' => filled($document->status_code)
                    ? trim((string) $document->status_code).' — '.trim((string) $document->status_message)
                    : trim((string) $document->status_message),
            ],
            'fiscal_document_id' => $document->id,
            'commercial_document_id' => $document->commercial_document_id,
            'entities' => $snapshot['entities'] ?? [],
            'suggested_specialists' => $snapshot['suggested_specialists'] ?? [],
            'agent_catalog' => $this->agentCatalog(),
            'correction_tools' => $this->correctionToolsFor($user),
        ];
    }

    /**
     * @return list<array{key: string, label: string, description: string}>
     */
    private function agentCatalog(): array
    {
        $catalog = collect($this->agentRegistry->catalog())->keyBy('key');

        return collect(self::AGENT_KEYS)
            ->map(fn (string $key) => $catalog->get($key))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<string, bool>
     */
    private function correctionToolsFor(User $user): array
    {
        $map = [];

        foreach (self::CORRECTION_PERMISSIONS as $tool => $permission) {
            if ($tool === 'propose_retransmit_fiscal_document') {
                $map[$tool] = $user->can('fiscal.documents.emit') || $user->can('commercial.sales.invoice');

                continue;
            }

            $map[$tool] = $user->can($permission);
        }

        return $map;
    }
}
