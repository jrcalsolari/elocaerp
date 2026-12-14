<?php

namespace App\Services\Cancellation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Exceptions\CancellationBlockedException;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Services\Commercial\RentalCancellationAssessor;
use App\Services\Deletion\ReferenceGuard;
use App\Services\Operation\SaleReturnService;
use Illuminate\Database\Eloquent\Model;

final class CancellationGuardRegistry
{
    /**
     * @return list<string>
     */
    public static function violations(Model $model): array
    {
        $rules = self::rulesFor($model);

        $violations = [];

        foreach ($rules as $rule) {
            $result = $rule($model);

            if (is_string($result) && $result !== '') {
                $violations[] = $result;
            }
        }

        return array_values(array_unique($violations));
    }

    public static function assertCanCancel(Model $model): void
    {
        $violations = self::violations($model);

        if ($violations !== []) {
            throw new CancellationBlockedException($violations);
        }
    }

    /**
     * @return list<callable(Model): (?string)>
     */
    private static function rulesFor(Model $model): array
    {
        return match ($model::class) {
            CommercialDocument::class => [
                function (CommercialDocument $doc) {
                    $status = $doc->status instanceof CommercialDocumentStatus
                        ? $doc->status
                        : CommercialDocumentStatus::tryFrom((string) $doc->status);

                    return match ($status) {
                        CommercialDocumentStatus::Completed => 'documento já concluído',
                        default => null,
                    };
                },
                fn (CommercialDocument $doc) => ReferenceGuard::blockingWhere(
                    FiscalDocument::class,
                    'documentos fiscais autorizados',
                    fn ($query) => $query
                        ->where('commercial_document_id', $doc->id)
                        ->where('status', 'authorized'),
                ),
                fn (CommercialDocument $doc) => ReferenceGuard::blockingWhere(
                    FiscalDocument::class,
                    'documentos fiscais aguardando retorno da SEFAZ',
                    fn ($query) => $query
                        ->where('commercial_document_id', $doc->id)
                        ->where('status', 'pending'),
                ),
                function (CommercialDocument $doc) {
                    if (app(RentalCancellationAssessor::class)->isRentalDocument($doc)) {
                        return app(RentalCancellationAssessor::class)->blockingReason($doc);
                    }

                    return null;
                },
                fn (CommercialDocument $doc) => app(RentalCancellationAssessor::class)->isRentalDocument($doc)
                    ? null
                    : ReferenceGuard::blockingWhere(
                        Shipment::class,
                        'envios em andamento',
                        fn ($query) => $query
                            ->where('origin_document_id', $doc->id)
                            ->where('status', '!=', 'cancelled'),
                    ),
                fn (CommercialDocument $doc) => app(RentalCancellationAssessor::class)->isRentalDocument($doc)
                    ? null
                    : ReferenceGuard::blockingWhere(
                        ReturnEntry::class,
                        'devoluções em andamento',
                        fn ($query) => $query
                            ->where('origin_document_id', $doc->id)
                            ->where('status', '!=', 'cancelled'),
                    ),
                fn (CommercialDocument $doc) => app(RentalCancellationAssessor::class)->isRentalDocument($doc)
                    ? null
                    : ReferenceGuard::blockingWhere(
                        BillingCycle::class,
                        'ciclos de cobrança faturados',
                        fn ($query) => $query
                            ->where('commercial_document_id', $doc->id)
                            ->where('status', 'invoiced'),
                    ),
                // QA2-COM-063: o cancelamento da devolução estorna as baixas do próprio reembolso.
                fn (CommercialDocument $doc) => app(RentalCancellationAssessor::class)->isRentalDocument($doc)
                    || $doc->type === CommercialDocumentType::SaleReturn
                    ? null
                    : ReferenceGuard::blockingWhere(
                        FinancialTitle::class,
                        'títulos financeiros pagos ou baixados',
                        fn ($query) => $query
                            ->where('commercial_document_id', $doc->id)
                            ->where(function ($q) {
                                $q->where('status', 'paid')
                                    ->orWhere('paid_amount', '>', 0);
                            }),
                    ),
                fn (CommercialDocument $doc) => ReferenceGuard::blockingWhere(
                    CommercialDocument::class,
                    $doc->type === CommercialDocumentType::Sale ? 'devoluções ou documentos filhos ativos' : 'documentos filhos ativos',
                    fn ($query) => $query
                        ->where('parent_id', $doc->id)
                        ->where('status', '!=', CommercialDocumentStatus::Cancelled->value)
                        // QA2-COM-063: a venda de troca é cancelada junto com a devolução.
                        ->when(
                            $doc->type === CommercialDocumentType::SaleReturn && filled($doc->metadata['exchange_sale_id'] ?? null),
                            fn ($children) => $children->whereKeyNot($doc->metadata['exchange_sale_id']),
                        ),
                ),
                fn (CommercialDocument $doc) => $doc->type === CommercialDocumentType::SaleReturn
                    ? (implode(', ', app(SaleReturnService::class)->cancellationViolations($doc)) ?: null)
                    : null,
                function (CommercialDocument $doc) {
                    if ($doc->type !== CommercialDocumentType::PurchaseOrder) {
                        return null;
                    }

                    $status = $doc->status instanceof CommercialDocumentStatus
                        ? $doc->status
                        : CommercialDocumentStatus::tryFrom((string) $doc->status);

                    if ($status !== CommercialDocumentStatus::Approved) {
                        return 'somente compras confirmadas podem ser canceladas';
                    }

                    return null;
                },
            ],
            FinancialTitle::class => [
                fn (FinancialTitle $title) => $title->hasDocumentOrigin()
                    ? 'título gerado por documento comercial — cancele ou estorne pelo documento de origem'
                    : null,
                function (FinancialTitle $title) {
                    return match ($title->status) {
                        'paid' => 'título já pago',
                        default => null,
                    };
                },
                fn (FinancialTitle $title) => $title->paid_amount > 0
                    ? 'título com valor baixado'
                    : null,
                fn (FinancialTitle $title) => ReferenceGuard::blocking(
                    FinancialSettlement::class,
                    'financial_title_id',
                    $title->id,
                    'baixas financeiras',
                ),
            ],
            default => [],
        };
    }
}
