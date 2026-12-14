<?php

namespace App\Services\Financial;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Enums\PaymentMethodType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\PaymentMethod;
use App\Services\Platform\PdvSettingService;
use App\Services\Status\StatusDefinitionService;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Support\Collection;

class FinancialDocumentPostingService
{
    public function __construct(
        private readonly StatusDefinitionService $statusDefinitions,
        private readonly SettlementService $settlementService,
        private readonly PdvSettingService $pdvSettings,
    ) {}

    /**
     * @return Collection<int, FinancialTitle>
     */
    public function postFromCommercialDocument(
        CommercialDocument $document,
        ?FiscalDocument $fiscalDocument = null,
        ?string $statusKey = null,
    ): Collection {
        $statusKey ??= $document->status instanceof \BackedEnum
            ? $document->status->value
            : (string) $document->status;

        $entityType = app(StatusModuleRegistry::class)->entityTypeForRecord($document) ?? EntityType::CommercialDocument;

        if (! $this->statusDefinitions->affectsFinancial($entityType, $statusKey)) {
            return collect();
        }

        /*
         * QA2-FIN-001: aprovações simultâneas serializam na linha do documento antes da checagem idempotente,
         * então só a primeira lança os títulos (a trava vale dentro da transação de quem chama).
         */
        CommercialDocument::query()->whereKey($document->getKey())->lockForUpdate()->first(['id']);

        if ($this->alreadyPosted($document)) {
            return FinancialTitle::query()
                ->where('commercial_document_id', $document->id)
                ->get();
        }

        $document->loadMissing(['parties.partner']);

        if ($fiscalDocument === null && $document->type === CommercialDocumentType::PurchaseOrder) {
            $fiscalId = $document->metadata['fiscal_document_id'] ?? null;

            if ($fiscalId) {
                $fiscalDocument = FiscalDocument::query()->find($fiscalId);
            } else {
                $fiscalDocument = FiscalDocument::query()
                    ->where('commercial_document_id', $document->id)
                    ->first();
            }
        }

        return match ($document->type) {
            CommercialDocumentType::Sale => $this->postSale($document, $fiscalDocument),
            CommercialDocumentType::ServiceOrder => $this->postServiceOrder($document, $fiscalDocument),
            CommercialDocumentType::PurchaseOrder => $this->postPurchase($document, $fiscalDocument),
            default => collect(),
        };
    }

    /**
     * @param  array<string, mixed>  $paymentMetadata
     * @return Collection<int, FinancialTitle>
     */
    public function postSaleReturnRefund(
        CommercialDocument $document,
        float $amount,
        array $paymentMetadata = [],
    ): Collection {
        if ($amount <= 0) {
            return collect();
        }

        // QA2-FIN-011: as partes da devolução são gravadas depois do create; a relação pode estar carregada vazia.
        $document->load(['parties.partner']);

        $metadata = array_merge($document->metadata ?? [], $paymentMetadata);
        $installments = collect($metadata['installments'] ?? [])
            ->filter(fn (array $installment) => (float) ($installment['amount'] ?? 0) > 0);

        if (($metadata['payment_terms'] ?? 'cash') === 'installments' && $installments->isNotEmpty()) {
            $installmentTotal = round($installments->sum(fn (array $installment) => (float) ($installment['amount'] ?? 0)), 2);

            if (abs($installmentTotal - $amount) > 0.009) {
                throw new \InvalidArgumentException('A soma das parcelas do estorno deve ser igual ao valor devolvido.');
            }

            return $this->createRefundInstallmentsFromPayload($document, $installments);
        }

        $document->metadata = $metadata;

        return $this->createInstallments(
            document: $document,
            type: FinancialTitleType::Payable,
            partnerId: $this->resolveRefundPartnerId($document),
            fiscalDocument: null,
            descriptionPrefix: $this->saleReturnRefundDescription($document),
            grossAmount: $amount,
            withholdingAmount: 0,
            netAmount: $amount,
        )->tap(fn (Collection $titles) => $this->autoSettleCreatedTitles($titles, $metadata));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $installments
     * @return Collection<int, FinancialTitle>
     */
    private function createRefundInstallmentsFromPayload(
        CommercialDocument $document,
        Collection $installments,
    ): Collection {
        $partnerId = $this->resolveRefundPartnerId($document);
        $total = $installments->count();
        $titles = collect();
        $descriptionPrefix = $this->saleReturnRefundDescription($document);

        foreach ($installments->values() as $index => $installment) {
            $paymentMethodName = $installment['payment_method'] ?? ($document->metadata['payment_method'] ?? null);
            $paymentMethod = filled($paymentMethodName)
                ? PaymentMethod::query()->where('name', $paymentMethodName)->where('active', true)->first()
                : null;

            $amount = (float) ($installment['amount'] ?? 0);
            $installmentNumber = $index + 1;

            $titles->push(FinancialTitle::query()->create([
                'type' => FinancialTitleType::Payable,
                'status' => 'open',
                'partner_id' => $partnerId,
                'commercial_document_id' => $document->id,
                'payment_method_id' => $paymentMethod?->id,
                'chart_of_account_id' => $this->resolveChartOfAccountId($document, FinancialTitleType::Payable),
                'cost_center_id' => $this->pdvSettings->costCenterId(),
                'gross_amount' => $amount,
                'withholding_amount' => 0,
                'amount' => $amount,
                'due_date' => $installment['due_date'] ?? now()->toDateString(),
                'issue_date' => $document->issue_date ?? now()->toDateString(),
                'installment' => $installmentNumber,
                'installments_total' => $total,
                'description' => $total > 1
                    ? "{$descriptionPrefix} ({$installmentNumber}/{$total})"
                    : $descriptionPrefix,
            ]));
        }

        $this->autoSettleCreatedTitles($titles, $document->metadata ?? []);

        return $titles;
    }

    public function alreadyPosted(CommercialDocument $document): bool
    {
        return FinancialTitle::query()
            ->where('commercial_document_id', $document->id)
            ->where('status', '!=', 'cancelled')
            ->exists();
    }

    /**
     * @return Collection<int, FinancialTitle>
     */
    private function postSale(CommercialDocument $document, ?FiscalDocument $fiscalDocument): Collection
    {
        $metadata = $document->metadata ?? [];
        $payments = collect($metadata['payments'] ?? [])
            ->filter(fn (array $payment) => (float) ($payment['amount'] ?? 0) > 0);

        if ($payments->count() > 1) {
            return $this->postSaleWithSplitPayments($document, $fiscalDocument, $payments);
        }

        return $this->createInstallments(
            document: $document,
            type: FinancialTitleType::Receivable,
            partnerId: $this->resolvePartnerId($document, ['customer', 'client']),
            fiscalDocument: $fiscalDocument,
            descriptionPrefix: 'Venda '.$document->number,
            grossAmount: $fiscalDocument?->gross_amount ?? $document->total,
            withholdingAmount: $fiscalDocument?->withholding_amount ?? 0,
            netAmount: $fiscalDocument?->net_amount ?? $document->total,
        )->tap(fn (Collection $titles) => $this->autoSettleCreatedTitles($titles, $document->metadata ?? []));
    }

    /**
     * @return Collection<int, FinancialTitle>
     */
    private function postServiceOrder(CommercialDocument $document, ?FiscalDocument $fiscalDocument): Collection
    {
        return $this->createInstallments(
            document: $document,
            type: FinancialTitleType::Receivable,
            partnerId: $this->resolvePartnerId($document, ['customer', 'client']),
            fiscalDocument: $fiscalDocument,
            descriptionPrefix: 'O.S. nº '.$document->number,
            grossAmount: $fiscalDocument?->gross_amount ?? $document->total,
            withholdingAmount: $fiscalDocument?->withholding_amount ?? 0,
            netAmount: $fiscalDocument?->net_amount ?? $document->total,
        )->tap(fn (Collection $titles) => $this->autoSettleCreatedTitles($titles, $document->metadata ?? []));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $payments
     * @return Collection<int, FinancialTitle>
     */
    private function postSaleWithSplitPayments(
        CommercialDocument $document,
        ?FiscalDocument $fiscalDocument,
        Collection $payments,
    ): Collection {
        $partnerId = $this->resolvePartnerId($document, ['customer', 'client']);
        $documentTotal = round((float) $document->total, 2);
        ['payments' => $payments, 'change' => $change] = $this->applyCashChange($payments, $documentTotal);
        $totalPayments = round($payments->sum(fn (array $payment) => (float) ($payment['amount'] ?? 0)), 2);

        if (abs($totalPayments - $documentTotal) > 0.009) {
            throw new \InvalidArgumentException('A soma dos pagamentos deve ser igual ao total da venda.');
        }

        if ($change > 0) {
            $document->update(['metadata' => array_merge($document->metadata ?? [], ['change_amount' => $change])]);
        }

        $titles = collect();
        $count = $payments->count();
        $descriptionPrefix = 'Venda '.$document->number;

        foreach ($payments->values() as $index => $payment) {
            $paymentMethodName = $payment['payment_method'] ?? null;
            $paymentMethod = filled($paymentMethodName)
                ? PaymentMethod::query()->where('name', $paymentMethodName)->where('active', true)->first()
                : null;
            $amount = (float) ($payment['amount'] ?? 0);
            $installmentNumber = $index + 1;

            $titles->push(FinancialTitle::query()->create([
                'type' => FinancialTitleType::Receivable,
                'status' => 'open',
                'partner_id' => $partnerId,
                'commercial_document_id' => $document->id,
                'fiscal_document_id' => $fiscalDocument?->id,
                'payment_method_id' => $paymentMethod?->id,
                'chart_of_account_id' => $this->resolveChartOfAccountId($document, FinancialTitleType::Receivable),
                'cost_center_id' => $this->pdvSettings->costCenterId(),
                'gross_amount' => $amount,
                'withholding_amount' => 0,
                'amount' => $amount,
                'due_date' => $payment['due_date'] ?? ($document->issue_date?->toDateString() ?? now()->toDateString()),
                'issue_date' => $document->issue_date ?? now()->toDateString(),
                'installment' => $installmentNumber,
                'installments_total' => $count,
                'description' => $count > 1
                    ? "{$descriptionPrefix} ({$installmentNumber}/{$count}) — {$paymentMethodName}"
                    : $descriptionPrefix,
            ]));
        }

        foreach ($titles as $title) {
            $title->loadMissing('paymentMethod');
            $paymentMetadata = [
                'payment_method' => $title->paymentMethod?->name,
                'payment_terms' => 'cash',
            ];

            if ($this->paymentMethodAutoConfirms($title->type, $title->paymentMethod)) {
                $accountId = $title->paymentMethod?->financial_account_id;

                if (filled($accountId)) {
                    $this->settlementService->settle($title->fresh(), [
                        'financial_account_id' => $accountId,
                        'payment_method_id' => $title->payment_method_id,
                        'amount' => $title->remainingAmount(),
                        'settled_at' => ($title->issue_date ?? now())->toDateString(),
                        'notes' => 'Confirmação automática à vista (pagamento múltiplo PDV)',
                    ]);
                }
            }
        }

        return $titles;
    }

    /**
     * QA2-COM-064: no pagamento em mais de uma forma, a soma pode passar do total só pela parte em dinheiro; o
     * excedente é troco (limitado ao dinheiro recebido) e sai das linhas em dinheiro, da última para a primeira.
     *
     * @param  Collection<int, array<string, mixed>>  $payments
     * @return array{payments: Collection<int, array<string, mixed>>, change: float}
     */
    public function applyCashChange(Collection $payments, float $documentTotal): array
    {
        $totalPayments = round($payments->sum(fn (array $payment) => (float) ($payment['amount'] ?? 0)), 2);
        $excess = round($totalPayments - $documentTotal, 2);

        if ($excess <= 0.009) {
            return ['payments' => $payments->values(), 'change' => 0.0];
        }

        $cashNames = PaymentMethod::query()
            ->where('type', PaymentMethodType::Cash->value)
            ->pluck('name')
            ->map(fn ($name) => mb_strtolower((string) $name))
            ->push('dinheiro')
            ->unique()
            ->all();
        $isCash = fn (array $payment) => in_array(mb_strtolower((string) ($payment['payment_method'] ?? '')), $cashNames, true);
        $cashTotal = round($payments->filter($isCash)->sum(fn (array $payment) => (float) ($payment['amount'] ?? 0)), 2);

        if ($excess > $cashTotal + 0.009) {
            throw new \InvalidArgumentException(sprintf(
                'A soma dos pagamentos passa do total da venda em R$ %s, e o troco só pode sair do dinheiro (R$ %s em dinheiro).',
                number_format($excess, 2, ',', '.'),
                number_format($cashTotal, 2, ',', '.'),
            ));
        }

        $left = $excess;
        $adjusted = $payments->values()->all();

        for ($index = count($adjusted) - 1; $index >= 0 && $left > 0.009; $index--) {
            if (! $isCash($adjusted[$index])) {
                continue;
            }

            $amount = (float) ($adjusted[$index]['amount'] ?? 0);
            $cut = min($amount, $left);
            $adjusted[$index]['received_amount'] = $amount;
            $adjusted[$index]['amount'] = round($amount - $cut, 2);
            $left = round($left - $cut, 2);
        }

        return [
            'payments' => collect($adjusted)->filter(fn (array $payment) => (float) ($payment['amount'] ?? 0) > 0)->values(),
            'change' => $excess,
        ];
    }

    /**
     * @return Collection<int, FinancialTitle>
     */
    private function postPurchase(CommercialDocument $document, ?FiscalDocument $fiscalDocument): Collection
    {
        $metadata = $document->metadata ?? [];
        $payments = collect($metadata['payments'] ?? [])
            ->filter(fn (array $payment) => (float) ($payment['amount'] ?? 0) > 0);

        $netAmount = (float) ($fiscalDocument?->net_amount ?? $document->total);

        if ($payments->isNotEmpty() && ($metadata['payment_terms'] ?? 'cash') === 'installments') {
            return $this->postPurchaseWithSplitPayments($document, $fiscalDocument, $payments, $netAmount);
        }

        return $this->createInstallments(
            document: $document,
            type: FinancialTitleType::Payable,
            partnerId: $this->resolvePartnerId($document, ['supplier']),
            fiscalDocument: $fiscalDocument,
            descriptionPrefix: 'Compra '.$document->number,
            grossAmount: $fiscalDocument?->gross_amount ?? $document->total,
            withholdingAmount: $fiscalDocument?->withholding_amount ?? 0,
            netAmount: $netAmount,
        );
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $payments
     * @return Collection<int, FinancialTitle>
     */
    private function postPurchaseWithSplitPayments(
        CommercialDocument $document,
        ?FiscalDocument $fiscalDocument,
        Collection $payments,
        float $documentTotal,
    ): Collection {
        $partnerId = $this->resolvePartnerId($document, ['supplier']);
        $totalPayments = round($payments->sum(fn (array $payment) => (float) ($payment['amount'] ?? 0)), 2);

        if (abs($totalPayments - $documentTotal) > 0.009) {
            throw new \InvalidArgumentException('A soma das parcelas deve ser igual ao total da compra.');
        }

        $metadata = $document->metadata ?? [];
        $defaultPaymentMethod = $this->resolvePaymentMethod($metadata);
        $titles = collect();
        $count = $payments->count();
        $descriptionPrefix = 'Compra '.$document->number;

        foreach ($payments->values() as $index => $payment) {
            $paymentMethodName = $payment['payment_method'] ?? $metadata['payment_method'] ?? null;
            $paymentMethod = filled($paymentMethodName)
                ? PaymentMethod::query()->where('name', $paymentMethodName)->where('active', true)->first()
                : $defaultPaymentMethod;
            $amount = (float) ($payment['amount'] ?? 0);
            $installmentNumber = (int) ($payment['installment_number'] ?? ($index + 1));

            $titles->push(FinancialTitle::query()->create([
                'type' => FinancialTitleType::Payable,
                'status' => 'open',
                'partner_id' => $partnerId,
                'commercial_document_id' => $document->id,
                'fiscal_document_id' => $fiscalDocument?->id,
                'payment_method_id' => $paymentMethod?->id,
                'chart_of_account_id' => $this->resolveChartOfAccountId($document, FinancialTitleType::Payable),
                'cost_center_id' => $this->pdvSettings->costCenterId(),
                'gross_amount' => $amount,
                'withholding_amount' => 0,
                'amount' => $amount,
                'due_date' => $payment['due_date'] ?? ($document->issue_date?->toDateString() ?? now()->toDateString()),
                'issue_date' => $document->issue_date ?? now()->toDateString(),
                'installment' => $installmentNumber,
                'installments_total' => $count,
                'description' => $count > 1
                    ? "{$descriptionPrefix} ({$installmentNumber}/{$count})"
                    : $descriptionPrefix,
            ]));
        }

        return $titles;
    }

    /**
     * @param  array<int, string>  $roles
     * @return Collection<int, FinancialTitle>
     */
    private function createInstallments(
        CommercialDocument $document,
        FinancialTitleType $type,
        ?string $partnerId,
        ?FiscalDocument $fiscalDocument,
        string $descriptionPrefix,
        mixed $grossAmount,
        mixed $withholdingAmount,
        mixed $netAmount,
    ): Collection {
        $metadata = $document->metadata ?? [];
        $installmentsTotal = $this->resolveInstallmentsCount($metadata);
        $paymentMethod = $this->resolvePaymentMethod($metadata);
        $intervalDays = $paymentMethod?->installment_interval_days ?? 30;
        $offsetDays = $paymentMethod?->first_installment_offset_days ?? 0;
        $baseDate = $document->issue_date ? $document->issue_date->copy() : now();
        $totalAmount = (float) $netAmount;
        $installmentAmount = round($totalAmount / $installmentsTotal, 2);
        // QA2-FIN-010: bruto e retenção são do documento inteiro; cada parcela leva a sua fração (resto na última).
        $grossTotal = (float) ($grossAmount ?? $totalAmount);
        $withholdingTotal = (float) ($withholdingAmount ?? 0);
        $installmentGross = round($grossTotal / $installmentsTotal, 2);
        $installmentWithholding = round($withholdingTotal / $installmentsTotal, 2);
        $titles = collect();

        for ($i = 1; $i <= $installmentsTotal; $i++) {
            $isLast = $i === $installmentsTotal;
            $amount = $isLast
                ? round($totalAmount - ($installmentAmount * ($installmentsTotal - 1)), 2)
                : $installmentAmount;
            $gross = $isLast
                ? round($grossTotal - ($installmentGross * ($installmentsTotal - 1)), 2)
                : $installmentGross;
            $withholding = $isLast
                ? round($withholdingTotal - ($installmentWithholding * ($installmentsTotal - 1)), 2)
                : $installmentWithholding;

            $dueDate = (clone $baseDate)->addDays($offsetDays + (($i - 1) * $intervalDays));

            $description = $installmentsTotal > 1
                ? "{$descriptionPrefix} ({$i}/{$installmentsTotal})"
                : $descriptionPrefix;

            $titles->push(FinancialTitle::query()->create([
                'type' => $type,
                'status' => 'open',
                'partner_id' => $partnerId,
                'commercial_document_id' => $document->id,
                'fiscal_document_id' => $fiscalDocument?->id,
                'payment_method_id' => $paymentMethod?->id,
                'chart_of_account_id' => $this->resolveChartOfAccountId($document, $type),
                'cost_center_id' => $this->pdvSettings->costCenterId(),
                'gross_amount' => $gross,
                'withholding_amount' => $withholding,
                'amount' => $amount,
                'due_date' => $dueDate,
                'issue_date' => $document->issue_date ?? now()->toDateString(),
                'installment' => $i,
                'installments_total' => $installmentsTotal,
                'description' => $description,
            ]));
        }

        return $titles;
    }

    public function saleReturnRefundDescription(CommercialDocument $document): string
    {
        $metadata = $document->metadata ?? [];
        $prefix = ($metadata['is_exchange'] ?? false) ? 'Troca' : 'Devolução';

        return "{$prefix} {$document->number}";
    }

    /**
     * @param  Collection<int, FinancialTitle>  $titles
     * @param  array<string, mixed>  $metadata
     */
    private function autoSettleCreatedTitles(Collection $titles, array $metadata): void
    {
        if (! $this->isCashPayment($metadata)) {
            return;
        }

        foreach ($titles as $title) {
            $title->loadMissing('paymentMethod');

            if (! $this->paymentMethodAutoConfirms($title->type, $title->paymentMethod)) {
                continue;
            }

            $accountId = $title->paymentMethod?->financial_account_id;

            if (! filled($accountId)) {
                continue;
            }

            $this->settlementService->settle($title->fresh(), [
                'financial_account_id' => $accountId,
                'payment_method_id' => $title->payment_method_id,
                'amount' => $title->remainingAmount(),
                'settled_at' => ($title->issue_date ?? now())->toDateString(),
                'notes' => 'Confirmação automática à vista',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function isCashPayment(array $metadata): bool
    {
        return ($metadata['payment_terms'] ?? 'cash') !== 'installments';
    }

    private function paymentMethodAutoConfirms(FinancialTitleType $type, ?PaymentMethod $method): bool
    {
        if ($method === null) {
            return false;
        }

        $configured = match ($method->auto_confirm) {
            'always' => true,
            'receivable' => $type === FinancialTitleType::Receivable,
            'payable' => $type === FinancialTitleType::Payable,
            default => false,
        };

        if ($configured) {
            return true;
        }

        return $method->type === 'cash';
    }

    /**
     * @param  array<int, string>  $roles
     */
    /**
     * QA2-FIN-011: o reembolso da devolução é pago ao cliente da devolução ou, na falta, ao cliente da venda de origem.
     */
    private function resolveRefundPartnerId(CommercialDocument $document): ?string
    {
        $partnerId = $this->resolvePartnerId($document, ['customer', 'client']);

        if ($partnerId !== null || ! filled($document->parent_id)) {
            return $partnerId;
        }

        $sale = CommercialDocument::query()->with('parties')->find($document->parent_id);

        return $sale !== null ? $this->resolvePartnerId($sale, ['customer', 'client']) : null;
    }

    private function resolvePartnerId(CommercialDocument $document, array $roles): ?string
    {
        return $document->parties
            ->first(fn ($party) => in_array($party->role, $roles, true))
            ?->partner_id;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function resolveInstallmentsCount(array $metadata): int
    {
        if (($metadata['payment_terms'] ?? 'cash') !== 'installments') {
            return 1;
        }

        $count = (int) ($metadata['installments_count'] ?? 1);

        return max(1, min($count, 120));
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function resolvePaymentMethod(array $metadata): ?PaymentMethod
    {
        // QA2-COM-042: a forma vai pelo id; o nome fica para documentos antigos e para o PDV.
        $methodId = $metadata['payment_method_id'] ?? null;

        if (filled($methodId)) {
            $method = PaymentMethod::query()->whereKey($methodId)->first();

            if ($method !== null) {
                return $method;
            }
        }

        $name = $metadata['payment_method'] ?? null;

        if (! filled($name)) {
            return null;
        }

        return PaymentMethod::query()
            ->where('active', true)
            ->where(fn ($query) => $query->where('name', $name)->orWhere('id', $name))
            ->first();
    }

    private function resolveChartOfAccountId(CommercialDocument $document, FinancialTitleType $type): ?string
    {
        if ($type === FinancialTitleType::Receivable && filled($document->pdv_session_id)) {
            return $this->pdvSettings->saleChartOfAccountId();
        }

        if ($type === FinancialTitleType::Payable && $document->type === CommercialDocumentType::SaleReturn) {
            $parent = $document->relationLoaded('parent')
                ? $document->parent
                : $document->parent()->first();

            if ($parent && filled($parent->pdv_session_id)) {
                return $this->pdvSettings->saleReturnChartOfAccountId();
            }
        }

        return null;
    }
}
