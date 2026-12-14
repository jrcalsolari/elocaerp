<?php

namespace App\Services\Deletion;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Exceptions\DeletionBlockedException;
use App\Models\AddressType;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\CashFlowEntry;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\CommercialDocumentParty;
use App\Models\ContactType;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldValue;
use App\Models\FinancialAccount;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Ncm;
use App\Models\OperationNature;
use App\Models\Partner;
use App\Models\PartnerAddress;
use App\Models\PartnerClassification;
use App\Models\PartnerContact;
use App\Models\PartnerOrigin;
use App\Models\PaymentMethod;
use App\Models\PdvCashSession;
use App\Models\PriceTable;
use App\Models\PriceTableItem;
use App\Models\Product;
use App\Models\ProductBomItem;
use App\Models\ProductSupplier;
use App\Models\ProductUnit;
use App\Models\ReturnEntry;
use App\Models\ServiceActivity;
use App\Models\Shipment;
use App\Models\StatusDefinition;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\TaxGroup;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Operation\SaleReturnService;
use App\Services\Status\StatusDefinitionService;
use Illuminate\Database\Eloquent\Model;

final class DeletionGuardRegistry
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

    public static function assertCanDelete(Model $model): void
    {
        $violations = self::violations($model);

        if ($violations !== []) {
            throw new DeletionBlockedException($violations);
        }
    }

    /**
     * @return list<callable(Model): (?string)>
     */
    private static function rulesFor(Model $model): array
    {
        return match ($model::class) {
            CommercialDocument::class => [
                // QA2-COM-063 (RN-AUD-02): devolução com efeito (entrada de estoque, abatimento, reembolso) se cancela.
                fn (CommercialDocument $doc) => $doc->type === CommercialDocumentType::SaleReturn
                    && app(SaleReturnService::class)->hasEffect($doc)
                    ? 'entrada de estoque e efeitos financeiros da devolução (cancele a devolução informando o motivo: o cancelamento estorna o estoque e os títulos)'
                    : null,
            ],
            Partner::class => [
                fn (Partner $p) => ReferenceGuard::blocking(FinancialTitle::class, 'partner_id', $p->id, 'títulos financeiros'),
                fn (Partner $p) => ReferenceGuard::blocking(FiscalDocument::class, 'partner_id', $p->id, 'documentos fiscais'),
                fn (Partner $p) => ReferenceGuard::blocking(CommercialDocumentParty::class, 'partner_id', $p->id, 'documentos comerciais'),
                fn (Partner $p) => ReferenceGuard::blocking(ProductSupplier::class, 'partner_id', $p->id, 'produtos fornecidos'),
            ],
            Product::class => [
                fn (Product $p) => ReferenceGuard::blocking(CommercialDocumentItem::class, 'product_id', $p->id, 'itens de documentos comerciais'),
                fn (Product $p) => ReferenceGuard::blocking(PriceTableItem::class, 'product_id', $p->id, 'tabelas de preço'),
                fn (Product $p) => ReferenceGuard::blocking(Asset::class, 'product_id', $p->id, 'bens patrimoniais'),
                fn (Product $p) => ReferenceGuard::blocking(StockBalance::class, 'product_id', $p->id, 'saldos de estoque'),
                fn (Product $p) => ReferenceGuard::blocking(StockMovement::class, 'product_id', $p->id, 'movimentações de estoque'),
                fn (Product $p) => ReferenceGuard::blocking(ProductBomItem::class, 'product_id', $p->id, 'composições de produto'),
                fn (Product $p) => ReferenceGuard::blocking(ProductBomItem::class, 'component_product_id', $p->id, 'composições como componente'),
            ],
            PriceTable::class => [
                function (PriceTable $table) {
                    $count = CommercialDocument::query()->where('price_table_id', $table->id)->count();

                    return $count > 0
                        ? "{$count} documento(s) comercial(is) que usam esta tabela (inative a tabela em vez de excluir)"
                        : null;
                },
            ],
            Branch::class => [
                fn (Branch $b) => ReferenceGuard::blocking(Warehouse::class, 'branch_id', $b->id, 'depósitos'),
                fn (Branch $b) => ReferenceGuard::blocking(CommercialDocument::class, 'branch_id', $b->id, 'documentos comerciais'),
                fn (Branch $b) => ReferenceGuard::blocking(FiscalDocument::class, 'branch_id', $b->id, 'documentos fiscais'),
                fn (Branch $b) => ReferenceGuard::blocking(Shipment::class, 'branch_id', $b->id, 'remessas'),
                fn (Branch $b) => ReferenceGuard::blocking(PdvCashSession::class, 'branch_id', $b->id, 'sessões de PDV'),
                fn (Branch $b) => ReferenceGuard::blocking(Asset::class, 'branch_id', $b->id, 'bens patrimoniais'),
            ],
            Warehouse::class => [
                fn (Warehouse $w) => ReferenceGuard::blocking(StockBalance::class, 'warehouse_id', $w->id, 'saldos de estoque'),
                fn (Warehouse $w) => ReferenceGuard::blocking(StockMovement::class, 'warehouse_id', $w->id, 'movimentações de estoque'),
                fn (Warehouse $w) => ReferenceGuard::blocking(Asset::class, 'warehouse_id', $w->id, 'bens patrimoniais'),
                fn (Warehouse $w) => ReferenceGuard::blocking(Shipment::class, 'warehouse_id', $w->id, 'remessas'),
                fn (Warehouse $w) => ReferenceGuard::blocking(ReturnEntry::class, 'warehouse_id', $w->id, 'devoluções'),
            ],
            User::class => [
                fn (User $u) => ReferenceGuard::blocking(Partner::class, 'commercial_responsible_id', $u->id, 'parceiros como responsável comercial'),
            ],
            ChartOfAccount::class => [
                fn (ChartOfAccount $a) => ReferenceGuard::blocking(ChartOfAccount::class, 'parent_id', $a->id, 'contas filhas'),
                fn (ChartOfAccount $a) => ReferenceGuard::blocking(CashFlowEntry::class, 'chart_of_account_id', $a->id, 'lançamentos de fluxo de caixa'),
            ],
            FinancialAccount::class => [
                fn (FinancialAccount $a) => ReferenceGuard::blocking(FinancialSettlement::class, 'financial_account_id', $a->id, 'baixas financeiras'),
                fn (FinancialAccount $a) => ReferenceGuard::blocking(CashFlowEntry::class, 'financial_account_id', $a->id, 'lançamentos de fluxo de caixa'),
            ],
            PaymentMethod::class => [
                fn (PaymentMethod $m) => ReferenceGuard::blocking(FinancialSettlement::class, 'payment_method_id', $m->id, 'baixas financeiras'),
            ],
            TaxGroup::class => [
                fn (TaxGroup $g) => ReferenceGuard::blocking(Product::class, 'default_tax_group_id', $g->id, 'produtos'),
                fn (TaxGroup $g) => ReferenceGuard::blocking(OperationNature::class, 'tax_group_id', $g->id, 'naturezas de operação'),
            ],
            ServiceActivity::class => [
                fn (ServiceActivity $a) => ReferenceGuard::blocking(Product::class, 'service_activity_id', $a->id, 'produtos'),
            ],
            Ncm::class => [
                fn (Ncm $n) => ReferenceGuard::blocking(Product::class, 'ncm_id', $n->id, 'produtos'),
            ],
            StatusDefinition::class => [
                fn (StatusDefinition $status) => $status->is_system
                    ? 'situação do sistema (renomeie ou desative em vez de excluir)'
                    : null,
                function (StatusDefinition $status) {
                    $inUse = app(StatusDefinitionService::class)->usageCount($status);

                    if ($inUse > 0) {
                        return "{$inUse} registro(s) nesta situação (escolha para onde movê-los ao excluir)";
                    }

                    return match ($status->entityTypeValue()) {
                        EntityType::Partner->value => ReferenceGuard::blocking(Partner::class, 'status', $status->key, 'parceiros'),
                        EntityType::Product->value => ReferenceGuard::blocking(Product::class, 'status', $status->key, 'produtos'),
                        default => null,
                    };
                },
            ],
            CustomFieldDefinition::class => [
                fn (CustomFieldDefinition $f) => ReferenceGuard::blocking(
                    CustomFieldValue::class,
                    'custom_field_definition_id',
                    $f->id,
                    'valores de campos extras',
                ),
            ],
            PartnerOrigin::class => [
                fn (PartnerOrigin $o) => ReferenceGuard::blocking(Partner::class, 'partner_origin_id', $o->id, 'parceiros'),
            ],
            PartnerClassification::class => [
                fn (PartnerClassification $c) => ReferenceGuard::blocking(Partner::class, 'partner_classification_id', $c->id, 'parceiros'),
            ],
            ProductUnit::class => [
                fn (ProductUnit $u) => ReferenceGuard::blockingWhere(
                    Product::class,
                    'produtos',
                    fn ($query) => $query->where('unit', $u->code)->orWhere('sale_unit', $u->code),
                ),
            ],
            AddressType::class => [
                fn (AddressType $t) => ReferenceGuard::blocking(PartnerAddress::class, 'type', $t->name, 'endereços de parceiros'),
            ],
            ContactType::class => [
                fn (ContactType $t) => ReferenceGuard::blocking(PartnerContact::class, 'role', $t->name, 'contatos de parceiros'),
            ],
            default => [],
        };
    }
}
