<?php

namespace App\Services\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ServiceActivity;
use App\Models\TaxGroup;
use App\Support\Fiscal\IcmsRuleResolver;
use Illuminate\Validation\ValidationException;

/**
 * RN-FAT-04 — parametrização mínima antes de faturar/emitir.
 */
class FiscalParametrizationGate
{
    public function __construct(
        private readonly WithholdingEngine $withholdingEngine,
    ) {}

    public function assertReady(
        ?Branch $branch,
        ?Partner $partner,
        ?CommercialDocument $document,
        int $year,
        ?FiscalDocumentType $fiscalType = null,
    ): void {
        $errors = $this->missing($branch, $partner, $document, $year, $fiscalType);

        if ($errors === []) {
            return;
        }

        throw ValidationException::withMessages($errors);
    }

    /**
     * @return array<string, string>
     */
    public function missing(
        ?Branch $branch,
        ?Partner $partner,
        ?CommercialDocument $document,
        int $year,
        ?FiscalDocumentType $fiscalType = null,
    ): array {
        $errors = [];

        if (! $branch?->crt) {
            $errors['branch.crt'] = 'Informe o CRT da filial antes de faturar (RN-FAT-04).';
        }
        if (! $branch?->tax_regime) {
            $errors['branch.tax_regime'] = 'Informe o regime tributário da filial.';
        }
        if (! $branch?->state_registration && (int) $branch?->crt === 3) {
            $errors['branch.state_registration'] = 'Informe a inscrição estadual da filial.';
        }
        if (! $branch?->ibge_code) {
            $errors['branch.ibge_code'] = 'Informe o código IBGE da filial.';
        }
        if (! ($branch?->address['state'] ?? null)) {
            $errors['branch.address_state'] = 'Informe a UF da filial emitente (origem ICMS/DIFAL).';
        }

        if ($partner && ! $this->partnerDocumentSatisfied($partner, $fiscalType)) {
            $errors['partner.document'] = 'Informe o documento do tomador.';
        }

        if ($partner) {
            $address = $partner->addresses()->where('is_primary', true)->first();
            if ($address && ! $address->ibge_code && ! $address->city) {
                $errors['partner.address'] = 'Informe o endereço com município/IBGE do tomador.';
            }
        }

        if ($year >= 2026 && $document) {
            $document->loadMissing(['items.product.serviceActivity', 'items.product.defaultTaxGroup']);
            $group = $document->items()->with('product.defaultTaxGroup')->first()?->product?->defaultTaxGroup;
            $ibsRule = $group?->resolveIbsCbsRule($branch?->id, $document->operation_nature_id);
            if ($group && (! $ibsRule?->class_trib_code || ! $ibsRule?->cst_code)) {
                $errors['tax_group.class_trib'] = 'Informe o par CST + cClassTrib no grupo tributário (ano ≥ 2026).';
            }

            foreach ($document->items as $item) {
                $product = $item->product;
                if (! $product?->is_service) {
                    continue;
                }
                if (! $product->service_activity_id) {
                    $errors['product.service_activity_id'] = 'Produto de serviço precisa de atividade LC 116 vinculada.';

                    continue;
                }
                $activity = $product->serviceActivity;
                if (! $activity?->service_code) {
                    $errors['service_activity.service_code'] = 'Atividade de serviço sem código LC 116.';
                }
                if (! $activity?->nbs_code) {
                    $errors['service_activity.nbs_code'] = 'Atividade de serviço sem código NBS (cNBS).';
                }
                if (! $activity?->incidence_ibge) {
                    $errors['service_activity.incidence_ibge'] = 'Atividade de serviço sem IBGE de incidência.';
                }
                if (! $activity?->taxation_code) {
                    $errors['service_activity.taxation_code'] = 'Atividade de serviço sem código municipal (cTribMun).';
                }
            }

            $this->validateWizardServiceMetadata($document, $errors);
            $this->validateInterstateGoodsIcms($document, $branch, $errors);
            $this->validatePublicPurchaserCommitment($document, $partner, $errors);
        }

        if ($document) {
            $this->validateSaleGoods($document, $branch, $partner, $errors);
        }

        return $errors;
    }

    private function partnerDocumentSatisfied(Partner $partner, ?FiscalDocumentType $fiscalType): bool
    {
        if ($partner->document || $partner->foreign_document || $partner->nif) {
            return true;
        }

        return $fiscalType === FiscalDocumentType::Nfce;
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function validatePublicPurchaserCommitment(?CommercialDocument $document, ?Partner $partner, array &$errors): void
    {
        if (! $document || ! $partner) {
            return;
        }

        $isPublic = $this->withholdingEngine->isPublicPurchaser($partner);
        if (! $isPublic) {
            return;
        }

        if (! $document->commitment_number && ! $document->public_process_number) {
            $errors['document.commitment_number'] = 'Tomador público exige empenho ou número de processo (RN-FAT-44).';
        }
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function validateWizardServiceMetadata(CommercialDocument $document, array &$errors): void
    {
        $metadata = $document->metadata ?? [];
        $additionalAmount = (float) ($metadata['additional_service_amount'] ?? 0);

        if ($additionalAmount <= 0) {
            return;
        }

        $serviceActivityId = $metadata['service_activity_id'] ?? null;
        if (! $serviceActivityId) {
            $errors['document.service_activity_id'] = 'Contrato com serviço acessório exige atividade LC 116 vinculada no wizard.';

            return;
        }

        $activity = ServiceActivity::query()->find($serviceActivityId);
        if (! $activity) {
            $errors['document.service_activity_id'] = 'Atividade de serviço do wizard não encontrada.';

            return;
        }

        if (! $activity->service_code) {
            $errors['document.service_activity.service_code'] = 'Atividade do wizard sem código LC 116.';
        }
        if (! $activity->nbs_code) {
            $errors['document.service_activity.nbs_code'] = 'Atividade do wizard sem código NBS (cNBS).';
        }
        if (! $activity->incidence_ibge) {
            $errors['document.service_activity.incidence_ibge'] = 'Atividade do wizard sem IBGE de incidência.';
        }
        if (! $activity->taxation_code) {
            $errors['document.service_activity.taxation_code'] = 'Atividade do wizard sem código municipal (cTribMun).';
        }
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function validateInterstateGoodsIcms(CommercialDocument $document, ?Branch $branch, array &$errors): void
    {
        $hasGoods = $document->items->contains(
            fn ($item) => $this->isGoodsProduct($item->product),
        );

        if (! $hasGoods) {
            return;
        }

        $branchState = strtoupper((string) ($branch?->address['state'] ?? ''));
        $partner = $document->parties()->whereIn('role', ['client', 'customer'])->first()?->partner;
        $destState = strtoupper((string) ($partner?->addresses()->where('is_primary', true)->value('state') ?? ''));

        if ($branchState === '' || $destState === '' || $branchState === $destState) {
            return;
        }

        $taxGroup = $this->resolveTaxGroupForDocument($document);
        if (! $taxGroup) {
            $errors['tax_group.icms'] = 'Mercadoria interestadual exige grupo tributário com regra ICMS da UF destino.';

            return;
        }

        $operationNatureId = $document->operation_nature_id;
        $destRule = IcmsRuleResolver::resolve($taxGroup, $destState, $branch?->id, $operationNatureId);
        $stateConfigured = $taxGroup->icmsRules
            ->contains(fn ($rule) => strtoupper((string) $rule->state_code) === $destState
                && IcmsRuleResolver::payloadIsConfigured($rule->attributesToArray()));

        if (! $stateConfigured && ! IcmsRuleResolver::payloadIsConfigured($destRule?->attributesToArray() ?? [])) {
            $errors['tax_group.icms_dest'] = "Configure regra ICMS para UF destino {$destState} no grupo tributário.";
        }
    }

    /**
     * NF-e de venda não pode sair com mercadoria sem NCM, origem, alíquota
     * do estado de destino ou endereço real do cliente.
     *
     * @param  array<string, string>  $errors
     */
    private function validateSaleGoods(CommercialDocument $document, ?Branch $branch, ?Partner $partner, array &$errors): void
    {
        $type = $document->type instanceof \BackedEnum ? $document->type->value : (string) $document->type;
        if ($type !== 'sale') {
            return;
        }

        $document->loadMissing(['items.product.ncm', 'items.product.defaultTaxGroup.icmsRules']);
        $partner?->loadMissing('addresses');

        $goods = $document->items->filter(
            fn ($item) => $item->product && ! $item->product->is_service,
        );
        if ($goods->isEmpty()) {
            return;
        }

        $address = $partner?->addresses->firstWhere('is_primary', true) ?? $partner?->addresses->first();
        $destState = strtoupper((string) ($address?->state ?? ''));
        if (
            ! $address
            || blank($address->street)
            || blank($address->number)
            || blank($address->neighborhood)
            || blank($address->city)
            || $destState === ''
            || blank($address->zip_code)
            || blank($address->ibge_code)
        ) {
            $errors['partner.address'] = 'O cliente precisa de endereço completo (logradouro, número, bairro, município, UF, CEP e código IBGE) para a NF-e.';
        }

        foreach ($goods as $item) {
            $product = $item->product;
            $ncm = preg_replace('/\D/', '', (string) ($product->ncm?->code ?? '')) ?? '';
            if (strlen($ncm) !== 8) {
                $errors['product.'.$product->id.'.ncm'] = 'O produto "'.$product->name.'" precisa de NCM com 8 dígitos.';
            }
            if ($product->origin === null || $product->origin === '') {
                $errors['product.'.$product->id.'.origin'] = 'O produto "'.$product->name.'" precisa da origem da mercadoria (0 a 8).';
            }
        }

        $simples = in_array((int) $branch?->crt, [1, 4], true);
        $taxGroup = $goods->first()?->product?->defaultTaxGroup
            ?? TaxGroup::query()->where('is_default', true)->where('active', true)->first();
        $taxGroup?->loadMissing('icmsRules');
        if (! $taxGroup && ! $simples) {
            $errors['tax_group'] = 'Defina o grupo tributário do produto para calcular o ICMS da venda.';

            return;
        }

        if ($simples || $destState === '') {
            return;
        }

        $rule = IcmsRuleResolver::resolve($taxGroup, $destState, $branch?->id, $document->operation_nature_id);
        $cst = str_pad((string) ($rule?->cst ?: '00'), 2, '0', STR_PAD_LEFT);
        $rate = (float) ($rule?->rate_percent ?? 0);

        if (in_array($cst, ['00', '10', '20', '51', '70', '90'], true) && $rate <= 0) {
            $errors['tax_group.icms.'.$destState] = 'O grupo "'.$taxGroup->name.'" não tem alíquota de ICMS para '.$destState.'. Cadastre a regra do estado antes de emitir a NF-e.';
        }

        if (! in_array($cst, ['20', '30', '40', '41', '50', '51', '70', '90'], true)) {
            return;
        }

        foreach ($goods as $item) {
            $code = strtoupper(trim((string) ($item->product->tax_benefit_code ?? '')));
            if ($code === '' || $code === 'SEM CBENEF') {
                $errors['product.'.$item->product->id.'.c_benef'] = 'O CST '.$cst.' exige o código de benefício fiscal do produto "'.$item->product->name.'" na UF '.$destState.'.';
            }
        }
    }

    private function isGoodsProduct(?Product $product): bool
    {
        if (! $product) {
            return false;
        }

        if ($product->is_service) {
            return false;
        }

        $category = strtolower((string) ($product->category?->name ?? ''));

        return ! str_contains($category, 'imóv') && ! str_contains($category, 'imovel');
    }

    private function resolveTaxGroupForDocument(CommercialDocument $document): ?TaxGroup
    {
        $productGroup = $document->items->first()?->product?->defaultTaxGroup;
        if ($productGroup) {
            return $productGroup;
        }

        return TaxGroup::query()->where('is_default', true)->where('active', true)->first();
    }
}
