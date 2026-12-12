<?php

namespace App\Services\Integrations\Inbound\Targets;

use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Http\Requests\Financial\StoreFinancialTitleRequest;
use App\Http\Requests\Financial\UpdateFinancialTitleRequest;
use App\Models\FinancialTitle;
use App\Services\Financial\FinancialTitleService;
use Illuminate\Database\Eloquent\Model;

/**
 * Conta a receber ou a pagar (tabela unificada financial_titles, discriminada por type).
 */
class FinancialTitleTarget extends AbstractInboundTarget
{
    public function __construct(
        private readonly FinancialTitleType $type,
    ) {}

    public function key(): string
    {
        return 'financial_title_'.$this->type->value;
    }

    public function label(): string
    {
        return $this->type === FinancialTitleType::Receivable ? 'Conta a receber' : 'Conta a pagar';
    }

    public function icon(): string
    {
        return $this->type === FinancialTitleType::Receivable ? 'hand-holding-dollar' : 'file-invoice-dollar';
    }

    public function group(): string
    {
        return 'Financeiro';
    }

    public function description(): string
    {
        return $this->type === FinancialTitleType::Receivable
            ? 'Cobranças vindas de gateways de pagamento e plataformas de assinatura.'
            : 'Despesas e boletos vindos de portais de fornecedores.';
    }

    public function modelClass(): string
    {
        return FinancialTitle::class;
    }

    public function table(): string
    {
        return 'financial_titles';
    }

    public function essentialFields(): array
    {
        return ['partner_id', 'description', 'amount', 'due_date', 'issue_date', 'payment_method_id'];
    }

    public function hiddenFields(): array
    {
        return [
            ...parent::hiddenFields(),
            'type',
            'settle_now',
            'financial_account_id',
            'settled_at',
            'duplicate_source_id',
            'commercial_document_id',
        ];
    }

    public function forcedValues(): array
    {
        return ['type' => $this->type->value];
    }

    public function storeRequest(): string
    {
        return StoreFinancialTitleRequest::class;
    }

    public function updateRequest(): string
    {
        return UpdateFinancialTitleRequest::class;
    }

    public function updateRouteParameter(): ?string
    {
        return 'financialTitle';
    }

    public function create(array $data): Model
    {
        unset($data['settle_now'], $data['financial_account_id'], $data['settled_at']);

        return app(FinancialTitleService::class)->create($data);
    }

    public function update(Model $record, array $data): Model
    {
        /** @var FinancialTitle $record */
        return app(FinancialTitleService::class)->update($record, $data);
    }

    protected function statusEntityType(): ?EntityType
    {
        return EntityType::FinancialTitle;
    }

    public function indexRoute(): ?string
    {
        return 'financial.titles.index';
    }

    public function permission(): string
    {
        return 'financial.titles.create';
    }

    public function recordLabel(Model $record): string
    {
        $description = (string) ($record->getAttribute('description') ?? '');
        $amount = number_format((float) $record->getAttribute('amount'), 2, ',', '.');

        return trim($description.' · R$ '.$amount, ' ·');
    }
}
