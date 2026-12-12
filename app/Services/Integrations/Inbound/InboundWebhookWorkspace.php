<?php

namespace App\Services\Integrations\Inbound;

use App\Ai\Support\ErpDataQuery\ErpDataQueryCatalog;
use App\Enums\InboundPrincipalRunMode;
use App\Enums\InboundSignatureAlgorithm;
use App\Enums\InboundSignatureEncoding;
use App\Enums\InboundWebhookDeliveryStatus;
use App\Enums\InboundWebhookOperationMode;
use App\Models\InboundWebhook;
use App\Models\InboundWebhookDelivery;
use App\Models\TenantMember;
use App\Models\User;
use App\Services\Integrations\Inbound\Targets\InboundTarget;
use Illuminate\Support\Facades\DB;

/**
 * Props da aba "Webhooks de entrada" da Central de agentes.
 */
class InboundWebhookWorkspace
{
    /** Tabelas oferecidas na transformação "Buscar no ERP", com rótulo amigável. */
    private const LOOKUP_TABLES = [
        'partners' => 'Clientes, fornecedores e demais cadastros',
        'products' => 'Produtos e serviços',
        'product_variants' => 'Variações de produto',
        'product_categories' => 'Categorias de produto',
        'product_units' => 'Unidades de medida',
        'branches' => 'Filiais',
        'warehouses' => 'Depósitos',
        'sales_channels' => 'Canais de venda',
        'price_tables' => 'Tabelas de preço',
        'payment_methods' => 'Formas de pagamento',
        'cost_centers' => 'Centros de custo',
        'chart_of_accounts' => 'Plano de contas',
        'financial_accounts' => 'Contas financeiras',
        'ncms' => 'NCM',
    ];

    public function __construct(
        private readonly InboundTargetRegistry $targets,
        private readonly InboundTargetFieldCatalog $fields,
        private readonly InboundWebhookPresenter $presenter,
        private readonly ErpDataQueryCatalog $dataCatalog,
        private readonly InboundMappingValidator $mappingValidator,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $stats = InboundWebhookDelivery::query()
            ->where('created_at', '>=', now()->subDay())
            ->where('is_test', false)
            ->groupBy('inbound_webhook_id')
            ->select('inbound_webhook_id')
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as succeeded', [InboundWebhookDeliveryStatus::Succeeded->value])
            ->selectRaw('sum(case when status in (?, ?) then 1 else 0 end) as failed', [InboundWebhookDeliveryStatus::Failed->value, InboundWebhookDeliveryStatus::Rejected->value])
            ->get()
            ->keyBy('inbound_webhook_id');

        return InboundWebhook::query()
            ->orderBy('name')
            ->get()
            ->map(function (InboundWebhook $webhook) use ($stats) {
                $row = $stats->get($webhook->id);

                return array_merge($this->presenter->webhook($webhook, [
                    'total' => (int) ($row->total ?? 0),
                    'succeeded' => (int) ($row->succeeded ?? 0),
                    'failed' => (int) ($row->failed ?? 0),
                ]), [
                    'mapping_issues' => $this->mappingValidator->issues($webhook),
                ]);
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function catalog(?User $user): array
    {
        return [
            'targets' => array_values(array_map(
                fn (InboundTarget $target) => array_merge($this->fields->describe($target), [
                    'allowed' => $user === null || $user->can($target->permission()),
                    'defaults' => $target->defaults(),
                ]),
                $this->targets->all(),
            )),
            'transforms' => InboundValueTransformer::catalog(),
            'filterOperators' => collect(InboundFilterEvaluator::OPERATORS)
                ->map(fn (string $label, string $value) => [
                    'value' => $value,
                    'label' => $label,
                    'valueless' => in_array($value, InboundFilterEvaluator::VALUELESS, true),
                    'list' => in_array($value, InboundFilterEvaluator::LIST_OPERATORS, true),
                ])
                ->values()
                ->all(),
            'matchModes' => collect(InboundFilterEvaluator::MATCH_MODES)
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
            'principalModes' => array_map(fn (InboundPrincipalRunMode $mode) => [
                'value' => $mode->value,
                'label' => $mode->label(),
                'description' => $mode->description(),
            ], InboundPrincipalRunMode::cases()),
            'operationModes' => array_map(fn (InboundWebhookOperationMode $mode) => [
                'value' => $mode->value,
                'label' => $mode->label(),
                'description' => $mode->description(),
            ], InboundWebhookOperationMode::cases()),
            'signatureAlgorithms' => array_map(fn (InboundSignatureAlgorithm $algorithm) => [
                'value' => $algorithm->value,
                'label' => $algorithm->label(),
            ], InboundSignatureAlgorithm::cases()),
            'signatureEncodings' => array_map(fn (InboundSignatureEncoding $encoding) => [
                'value' => $encoding->value,
                'label' => $encoding->label(),
            ], InboundSignatureEncoding::cases()),
            'lookupTables' => $this->lookupTables(),
            'actingUsers' => $this->actingUsers(),
            'listenMinutes' => (int) config('automation.inbound_webhooks.listen_minutes', 10),
            'secretGraceHours' => (int) config('automation.inbound_webhooks.secret_grace_hours', 24),
        ];
    }

    /**
     * @return array{webhook_id: string, items: list<array<string, mixed>>, counts: array<string, int>}|null
     */
    public function deliveries(?string $webhookId, ?string $status): ?array
    {
        if ($webhookId === null || ! InboundWebhook::query()->whereKey($webhookId)->exists()) {
            return null;
        }

        $query = InboundWebhookDelivery::query()
            ->where('inbound_webhook_id', $webhookId)
            ->latest('created_at')
            ->limit(100);

        if ($status !== null && InboundWebhookDeliveryStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        $counts = InboundWebhookDelivery::query()
            ->where('inbound_webhook_id', $webhookId)
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();

        return [
            'webhook_id' => $webhookId,
            'items' => $query->get()->map(fn (InboundWebhookDelivery $delivery) => $this->presenter->deliverySummary($delivery))->all(),
            'counts' => $counts,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function delivery(?string $deliveryId): ?array
    {
        if ($deliveryId === null) {
            return null;
        }

        $delivery = InboundWebhookDelivery::query()->find($deliveryId);

        return $delivery !== null ? $this->presenter->deliveryDetail($delivery) : null;
    }

    /**
     * @return list<array{table: string, label: string, columns: list<array{name: string, label: string}>}>
     */
    private function lookupTables(): array
    {
        $tables = [];

        foreach (self::LOOKUP_TABLES as $table => $label) {
            if (! $this->dataCatalog->isAllowed($table)) {
                continue;
            }

            $tables[] = [
                'table' => $table,
                'label' => $label,
                'columns' => array_values(array_map(fn (array $column) => [
                    'name' => $column['name'],
                    'label' => $column['comment'] !== '' ? $column['name'].' — '.mb_strimwidth($column['comment'], 0, 60, '…') : $column['name'],
                ], array_filter(
                    $this->dataCatalog->columns($table),
                    fn (array $column) => ! in_array($column['name'], ['id', 'created_at', 'updated_at', 'deleted_at'], true),
                ))),
            ];
        }

        return $tables;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function actingUsers(): array
    {
        return TenantMember::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (TenantMember $member) => ['value' => (string) $member->id, 'label' => $member->name.' ('.$member->email.')'])
            ->values()
            ->all();
    }
}
