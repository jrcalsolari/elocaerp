<?php

namespace App\Services\Commercial;

use App\Models\CommercialDocument;
use App\Models\OperationalCommitment;
use App\Models\Product;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * RN-DSP-09, política estrita (a única implementada; projetada e com aprovação ficam como evolução):
 * a locação não grava quantidade acima do saldo livre no período (pior caso: confirmado + projetado + em risco,
 * o mesmo número que o `check` mostra no formulário).
 *
 * Na edição, só o aumento de quantidade ou o item novo é validado, descontando os compromissos da própria locação.
 * Uma locação já gravada com excesso continua editável nos outros campos. Mudou o período ou o depósito, todos os
 * itens são validados de novo.
 *
 * RN-AUD-06 (QA2-COM-022/027): é o validador único da locação. `RentalService::create/update` chama
 * `assertCanSave()`, então tela, conversão de orçamento, API v1, duplicação, integrações e copiloto obedecem às
 * mesmas exigências (cliente, ao menos um produto e saldo livre). O FormRequest da tela usa `violationsFor()` só
 * para devolver o erro no campo antes do controller (inclusive na prévia do copiloto).
 */
class RentalAvailabilityGuard
{
    /**
     * Uma locação pode durar meses: a validação percorre o período inteiro, não o recorte de 31 dias da tela.
     */
    public const MAX_CHECK_DAYS = 400;

    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly AvailabilityInventory $inventory,
    ) {}

    /**
     * RN-PRD-07 / RN-DSP-09 (QA2-COM-051): a venda tira o bem (ou a quantidade) do pool de locação de hoje em diante.
     * Recusa quando isso deixaria sem saldo uma locação ativa ou futura do mesmo depósito (pior caso, o mesmo número
     * da matriz e do `check`), ou quando o próprio bem está reservado para uma locação. Devolve a mensagem de recusa
     * (null = pode vender). Chamado pelo serviço da venda, porta única de tela, API e copiloto (RN-AUD-06).
     */
    public function saleCommitmentViolation(
        Product $product,
        ?string $warehouseId,
        float $quantity = 1.0,
        ?string $assetId = null,
    ): ?string {
        $snapshot = $this->inventory->stockSnapshot($product, $warehouseId);

        if (($snapshot['tracks_stock'] ?? false) !== true) {
            return null;
        }

        $today = now()->toDateString();
        $end = now()->addDays(self::MAX_CHECK_DAYS - 1)->toDateString();
        $commitments = $this->inventory->commitmentsForProducts([$product->id], $today, $end, $warehouseId);

        if ($commitments->isEmpty()) {
            return null;
        }

        if ($assetId !== null) {
            $ownCommitments = $commitments->filter(fn (OperationalCommitment $commitment) => (string) $commitment->asset_id === $assetId);

            if ($ownCommitments->isNotEmpty()) {
                return $this->saleCommitmentMessage($ownCommitments, true, null);
            }
        }

        foreach ($this->inventory->dateRange($today, $end, self::MAX_CHECK_DAYS) as $date) {
            $dayCommitments = $commitments->filter(fn (OperationalCommitment $commitment) => $this->inventory->occupiesDate($commitment, $date));

            if ($dayCommitments->isEmpty()) {
                continue;
            }

            $free = (float) ($this->inventory->dayCell($snapshot, $dayCommitments, $date)['available_worst'] ?? 0);

            if ($free - $quantity < -0.0001) {
                return $this->saleCommitmentMessage($dayCommitments, $assetId !== null, max(0.0, $free));
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, OperationalCommitment>  $commitments
     */
    private function saleCommitmentMessage(Collection $commitments, bool $isAsset, ?float $free): string
    {
        $documentIds = $commitments
            ->map(fn (OperationalCommitment $commitment) => (string) ($commitment->commercial_document_id ?: $commitment->origin_document_id))
            ->filter()
            ->unique()
            ->values();
        $numbers = CommercialDocument::query()->whereIn('id', $documentIds->all())->pluck('number', 'id');

        $parts = $commitments
            ->unique(fn (OperationalCommitment $commitment) => (string) ($commitment->commercial_document_id ?: $commitment->origin_document_id ?: $commitment->id))
            ->map(function (OperationalCommitment $commitment) use ($numbers): string {
                $documentId = (string) ($commitment->commercial_document_id ?: $commitment->origin_document_id);
                $label = $numbers[$documentId] ?? 'sem número';
                $start = $commitment->start_date ? Carbon::parse($commitment->start_date)->format('d/m') : null;
                $end = $commitment->end_date ? Carbon::parse($commitment->end_date)->format('d/m') : null;

                return trim($label.($start ? " de {$start}".($end ? " a {$end}" : '') : ''));
            })
            ->values();

        $subject = $isAsset ? 'Bem comprometido' : 'Quantidade comprometida';
        $target = $parts->count() === 1 ? 'com a locação '.$parts->first() : 'com as locações '.$parts->join(', ', ' e ');
        $balance = $free === null ? '' : ' (saldo livre no período: '.$this->formatQuantity($free).')';

        return "{$subject} {$target}{$balance}. A venda deixaria a locação sem equipamento: escolha outro bem ou depósito, ou ajuste a locação antes de vender.";
    }

    /**
     * @param  array<string, mixed>  $data  payload da locação (mesmas chaves do StoreCommercialDocumentRequest)
     * @param  CommercialDocument|null  $existing  locação gravada, antes da alteração (edição)
     *
     * @throws ValidationException
     */
    public function assertCanSave(array $data, ?CommercialDocument $existing = null): void
    {
        $errors = $this->requirementViolations($data);

        if ($errors === []) {
            $errors = $this->violationsFor($data, $existing);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * QA2-COM-070 (RN-DSP-09): a checagem do saldo livre e a gravação dos compromissos ficam na mesma trava.
     * Chamado como primeira instrução da transação que grava a locação: trava os produtos (linha do produto,
     * `lockForUpdate`) e só então relê o saldo livre. Duas criações simultâneas do mesmo produto se enfileiram, e a
     * segunda enxerga o compromisso da primeira (no MySQL, a leitura consistente da transação nasce depois da trava).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function assertCanSaveLocked(array $data, ?CommercialDocument $existing = null): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('A checagem travada do saldo livre precisa rodar dentro da transação que grava a locação.');
        }

        $this->lockProducts(collect((array) ($data['items'] ?? []))
            ->map(fn ($item) => is_array($item) ? (string) ($item['product_id'] ?? '') : '')
            ->all());

        $this->assertCanSave($data, $existing);
    }

    /**
     * Trava as linhas dos produtos (ordem fixa por id, para não haver deadlock entre locações com vários produtos).
     *
     * @param  iterable<int, string|null>  $productIds
     */
    public function lockProducts(iterable $productIds): void
    {
        $ids = collect($productIds)->filter()->map(fn ($id) => (string) $id)->unique()->sort()->values();

        if ($ids->isEmpty()) {
            return;
        }

        Product::query()
            ->withoutGlobalScopes()
            ->whereIn('id', $ids->all())
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');
    }

    /**
     * Exigências mínimas da locação: cliente e ao menos um produto.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public function requirementViolations(array $data): array
    {
        $errors = [];

        if (! filled($data['partner_id'] ?? null)) {
            $errors['partner_id'] = 'Selecione o cliente.';
        }

        $hasProduct = collect((array) ($data['items'] ?? []))
            ->contains(fn ($item) => is_array($item) && filled($item['product_id'] ?? null));

        if (! $hasProduct) {
            $errors['items'] = 'Adicione pelo menos um produto.';
        }

        return $errors;
    }

    /**
     * Saldo livre resolvido a partir do payload: período (início → emissão → hoje, como o RentalService grava) e
     * depósito (informado → o da locação gravada → padrão da filial, só na criação).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public function violationsFor(array $data, ?CommercialDocument $existing = null): array
    {
        $warehouseId = array_key_exists('warehouse_id', $data) ? $data['warehouse_id'] : $existing?->warehouse_id;

        if (! filled($warehouseId) && $existing === null && filled($data['branch_id'] ?? null)) {
            $warehouseId = Warehouse::defaultIdForBranch((string) $data['branch_id']);
        }

        $startDate = ($data['start_date'] ?? null) ?: $existing?->start_date?->toDateString() ?: ($data['issue_date'] ?? null);

        if (! filled($startDate) && $existing === null) {
            $startDate = now()->toDateString();
        }

        return $this->violations(
            (array) ($data['items'] ?? []),
            filled($startDate) ? (string) $startDate : null,
            ($data['end_date'] ?? null) ?: $existing?->end_date?->toDateString(),
            filled($warehouseId) ? (string) $warehouseId : null,
            $existing,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, string> erros por campo (`items.{i}.quantity`)
     */
    public function violations(
        array $items,
        ?string $startDate,
        ?string $endDate,
        ?string $warehouseId,
        ?CommercialDocument $existing = null,
    ): array {
        if (! filled($startDate)) {
            return [];
        }

        $start = Carbon::parse($startDate)->toDateString();
        $end = filled($endDate) ? Carbon::parse($endDate)->toDateString() : $start;
        $warehouseId = filled($warehouseId) ? (string) $warehouseId : null;

        $requested = [];
        $firstIndex = [];

        foreach ($items as $index => $item) {
            $productId = (string) ($item['product_id'] ?? '');

            if ($productId === '' || (bool) ($item['is_service'] ?? false)) {
                continue;
            }

            $requested[$productId] = ($requested[$productId] ?? 0.0) + (float) ($item['quantity'] ?? 1);
            $firstIndex[$productId] ??= $index;
        }

        if ($requested === []) {
            return [];
        }

        $previous = $this->previousQuantities($existing, $start, $end, $warehouseId);
        $errors = [];

        foreach ($requested as $productId => $quantity) {
            if ($previous !== null && $quantity <= ($previous[$productId] ?? 0.0) + 0.0001) {
                continue;
            }

            $check = $this->availability->check(
                $productId,
                $start,
                $end,
                $warehouseId,
                $existing?->id,
                self::MAX_CHECK_DAYS,
            );

            if (($check['tracks_stock'] ?? false) !== true) {
                continue;
            }

            $free = max(0.0, (float) ($check['available_qty'] ?? 0));

            if ($quantity <= $free + 0.0001) {
                continue;
            }

            $errors["items.{$firstIndex[$productId]}.quantity"] = sprintf(
                'Saldo livre no período: %s; pedido: %s. Reduza a quantidade ou escolha outro período ou depósito.',
                $this->formatQuantity($free),
                $this->formatQuantity($quantity),
            );
        }

        return $errors;
    }

    /**
     * Quantidade já gravada por produto. Null quando a locação é nova ou o período/depósito mudou
     * (nesses casos todos os itens são validados).
     *
     * @return array<string, float>|null
     */
    private function previousQuantities(?CommercialDocument $existing, string $start, string $end, ?string $warehouseId): ?array
    {
        if ($existing === null) {
            return null;
        }

        $existingStart = $existing->start_date?->toDateString();
        $existingEnd = $existing->end_date?->toDateString() ?? $existingStart;

        if ($existingStart !== $start || $existingEnd !== $end || (string) ($existing->warehouse_id ?? '') !== (string) ($warehouseId ?? '')) {
            return null;
        }

        return $existing->items()
            ->whereNotNull('product_id')
            ->get(['product_id', 'quantity'])
            ->groupBy(fn ($item) => (string) $item->product_id)
            ->map(fn ($group) => (float) $group->sum('quantity'))
            ->all();
    }

    private function formatQuantity(float $value): string
    {
        $rounded = round($value, 4);

        return abs($rounded - (int) $rounded) < 0.0001
            ? (string) (int) $rounded
            : rtrim(rtrim(number_format($rounded, 4, ',', ''), '0'), ',');
    }
}
