<?php

namespace App\Ai\Support;

use App\Ai\Catalog\LookupAgentCatalog;
use App\Models\AiConversation;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\ContractTemplate;
use App\Models\CostCenter;
use App\Models\CustomFieldDefinition;
use App\Models\FinancialAccount;
use App\Models\FiscalInterstateRate;
use App\Models\Ncm;
use App\Models\OperationNature;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\PdvRegister;
use App\Models\PdvScale;
use App\Models\PriceTable;
use App\Models\Product;
use App\Models\ProductLabel;
use App\Models\ProductUnit;
use App\Models\ServiceActivity;
use App\Models\StatusDefinition;
use App\Models\TaxGroup;
use App\Models\Warehouse;
use Illuminate\Support\Str;

/**
 * Entidades identificadas durante a conversa (partner, etc.).
 * Persistidas em ai_conversations.context.entities — variáveis de sessão do assistente.
 */
final class ConversationEntityStore
{
    /**
     * @param  array<string, mixed>|null  $conversationContext
     * @return array<string, mixed>|null
     */
    public function get(?array $conversationContext, string $type): ?array
    {
        $entity = $conversationContext['entities'][$type] ?? null;

        return is_array($entity) ? $entity : null;
    }

    public function partnerId(?array $conversationContext): ?string
    {
        $partner = $this->get($conversationContext, 'partner');
        $id = is_array($partner) ? ($partner['id'] ?? null) : null;

        return is_string($id) && Str::isUuid($id) ? $id : null;
    }

    /**
     * Mescla contexto da tela (request) com entidades já salvas na conversa.
     *
     * @param  array<string, mixed>|null  $stored
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    public function mergeConversationContext(?array $stored, array $incoming): array
    {
        $stored = is_array($stored) ? $stored : [];
        $entities = $stored['entities'] ?? [];

        if (! is_array($entities)) {
            $entities = [];
        }

        $merged = array_merge($stored, $incoming);
        $merged['entities'] = $entities;

        // Registro aberto e seleção refletem a tela AGORA: sem eles na requisição, não herdam da conversa.
        foreach (['record', 'selected_ids'] as $screenStateKey) {
            if (! array_key_exists($screenStateKey, $incoming)) {
                unset($merged[$screenStateKey]);
            }
        }

        return $merged;
    }

    public function rememberPartner(AiConversation $conversation, array $toolResult): void
    {
        $partnerId = $toolResult['partner_id'] ?? $toolResult['applied']['partner_id'] ?? null;

        if (! is_string($partnerId) || ! Str::isUuid($partnerId)) {
            return;
        }

        $partner = Partner::query()->find($partnerId);

        $this->remember($conversation, 'partner', [
            'id' => $partnerId,
            'name' => $toolResult['name'] ?? $partner?->name,
            'document' => $partner?->document,
        ]);
    }

    public function rememberProduct(AiConversation $conversation, array $toolResult): void
    {
        $productId = $toolResult['product_id'] ?? null;

        if (! is_string($productId) || ! Str::isUuid($productId)) {
            return;
        }

        $product = Product::query()->find($productId);

        if ($product?->is_service) {
            return;
        }

        $this->remember($conversation, 'product', [
            'id' => $productId,
            'name' => $toolResult['name'] ?? $product?->name,
            'sku' => $product?->sku,
        ]);
    }

    public function rememberService(AiConversation $conversation, array $toolResult): void
    {
        $serviceId = $toolResult['service_id'] ?? $toolResult['product_id'] ?? null;

        if (! is_string($serviceId) || ! Str::isUuid($serviceId)) {
            return;
        }

        $service = Product::query()->catalogServices()->find($serviceId);

        $this->remember($conversation, 'service', [
            'id' => $serviceId,
            'name' => $toolResult['name'] ?? $service?->name,
            'sku' => $service?->sku,
        ]);
    }

    public function rememberServiceActivity(AiConversation $conversation, array $toolResult): void
    {
        $activityId = $toolResult['service_activity_id'] ?? null;

        if (! is_string($activityId) || ! Str::isUuid($activityId)) {
            return;
        }

        $activity = ServiceActivity::query()->find($activityId);

        $this->remember($conversation, 'service_activity', [
            'id' => $activityId,
            'description' => $toolResult['description'] ?? $activity?->description,
            'service_code' => $activity?->service_code,
        ]);
    }

    public function rememberProductUnit(AiConversation $conversation, array $toolResult): void
    {
        $unitId = $toolResult['product_unit_id'] ?? null;

        if (! is_string($unitId) || ! Str::isUuid($unitId)) {
            return;
        }

        $unit = ProductUnit::query()->find($unitId);

        $this->remember($conversation, 'product_unit', [
            'id' => $unitId,
            'code' => $toolResult['code'] ?? $unit?->code,
            'name' => $toolResult['name'] ?? $unit?->name,
        ]);
    }

    public function rememberLookup(AiConversation $conversation, array $toolResult): void
    {
        $lookupKey = $toolResult['lookup_key'] ?? null;

        if (! is_string($lookupKey) || $lookupKey === '') {
            return;
        }

        try {
            $definition = app(LookupAgentCatalog::class)->get($lookupKey);
        } catch (\InvalidArgumentException) {
            return;
        }

        $entityIdKey = $definition['entity_id_key'];
        $recordId = $toolResult[$entityIdKey] ?? null;

        if (! is_string($recordId) || ! Str::isUuid($recordId)) {
            return;
        }

        $this->remember($conversation, $definition['entity_type'], [
            'id' => $recordId,
            'name' => $toolResult['name'] ?? null,
        ]);
    }

    public function rememberBranch(AiConversation $conversation, array $toolResult): void
    {
        $branchId = $toolResult['branch_id'] ?? null;

        if (! is_string($branchId) || ! Str::isUuid($branchId)) {
            return;
        }

        $branch = Branch::query()->find($branchId);

        $this->remember($conversation, 'branch', [
            'id' => $branchId,
            'name' => $toolResult['name'] ?? $branch?->name,
            'document' => $branch?->document,
        ]);
    }

    public function rememberWarehouse(AiConversation $conversation, array $toolResult): void
    {
        $warehouseId = $toolResult['warehouse_id'] ?? null;

        if (! is_string($warehouseId) || ! Str::isUuid($warehouseId)) {
            return;
        }

        $warehouse = Warehouse::query()->find($warehouseId);

        $this->remember($conversation, 'warehouse', [
            'id' => $warehouseId,
            'name' => $toolResult['name'] ?? $warehouse?->name,
            'code' => $toolResult['code'] ?? $warehouse?->code,
        ]);
    }

    public function rememberPriceTable(AiConversation $conversation, array $toolResult): void
    {
        $tableId = $toolResult['price_table_id'] ?? null;

        if (! is_string($tableId) || ! Str::isUuid($tableId)) {
            return;
        }

        $table = PriceTable::query()->find($tableId);

        $this->remember($conversation, 'price_table', [
            'id' => $tableId,
            'name' => $toolResult['name'] ?? $table?->name,
        ]);
    }

    public function rememberTaxGroup(AiConversation $conversation, array $toolResult): void
    {
        $taxGroupId = $toolResult['tax_group_id'] ?? null;

        if (! is_string($taxGroupId) || ! Str::isUuid($taxGroupId)) {
            return;
        }

        $taxGroup = TaxGroup::query()->find($taxGroupId);

        $this->remember($conversation, 'tax_group', [
            'id' => $taxGroupId,
            'name' => $toolResult['name'] ?? $taxGroup?->name,
        ]);
    }

    public function rememberNcm(AiConversation $conversation, array $toolResult): void
    {
        $ncmId = $toolResult['ncm_id'] ?? null;

        if (! is_string($ncmId) || ! Str::isUuid($ncmId)) {
            return;
        }

        $ncm = Ncm::query()->find($ncmId);

        $this->remember($conversation, 'ncm', [
            'id' => $ncmId,
            'code' => $toolResult['code'] ?? $ncm?->formatted_code,
            'description' => $toolResult['description'] ?? $ncm?->description,
        ]);
    }

    public function rememberOperationNature(AiConversation $conversation, array $toolResult): void
    {
        $natureId = $toolResult['operation_nature_id'] ?? null;

        if (! is_string($natureId) || ! Str::isUuid($natureId)) {
            return;
        }

        $nature = OperationNature::query()->find($natureId);

        $this->remember($conversation, 'operation_nature', [
            'id' => $natureId,
            'name' => $toolResult['name'] ?? $nature?->name,
        ]);
    }

    public function rememberInterstateRate(AiConversation $conversation, array $toolResult): void
    {
        $rateId = $toolResult['interstate_rate_id'] ?? null;

        if (! is_string($rateId) || ! Str::isUuid($rateId)) {
            return;
        }

        $rate = FiscalInterstateRate::query()->find($rateId);

        $this->remember($conversation, 'interstate_rate', [
            'id' => $rateId,
            'origin_state' => $toolResult['origin_state'] ?? $rate?->origin_state,
            'dest_state' => $toolResult['dest_state'] ?? $rate?->dest_state,
        ]);
    }

    public function rememberContractTemplate(AiConversation $conversation, array $toolResult): void
    {
        $templateId = $toolResult['contract_template_id'] ?? null;

        if (! is_string($templateId) || ! Str::isUuid($templateId)) {
            return;
        }

        $template = ContractTemplate::query()->find($templateId);

        $this->remember($conversation, 'contract_template', [
            'id' => $templateId,
            'name' => $toolResult['name'] ?? $template?->name,
        ]);
    }

    public function rememberChartOfAccount(AiConversation $conversation, array $toolResult): void
    {
        $accountId = $toolResult['chart_of_account_id'] ?? null;

        if (! is_string($accountId) || ! Str::isUuid($accountId)) {
            return;
        }

        $account = ChartOfAccount::query()->find($accountId);

        $this->remember($conversation, 'chart_of_account', [
            'id' => $accountId,
            'code' => $toolResult['code'] ?? $account?->code,
            'name' => $toolResult['name'] ?? $account?->name,
        ]);
    }

    public function rememberCostCenter(AiConversation $conversation, array $toolResult): void
    {
        $centerId = $toolResult['cost_center_id'] ?? null;

        if (! is_string($centerId) || ! Str::isUuid($centerId)) {
            return;
        }

        $center = CostCenter::query()->find($centerId);

        $this->remember($conversation, 'cost_center', [
            'id' => $centerId,
            'code' => $toolResult['code'] ?? $center?->code,
            'name' => $toolResult['name'] ?? $center?->name,
        ]);
    }

    public function rememberPaymentMethod(AiConversation $conversation, array $toolResult): void
    {
        $methodId = $toolResult['payment_method_id'] ?? null;

        if (! is_string($methodId) || ! Str::isUuid($methodId)) {
            return;
        }

        $method = PaymentMethod::query()->find($methodId);

        $this->remember($conversation, 'payment_method', [
            'id' => $methodId,
            'name' => $toolResult['name'] ?? $method?->name,
        ]);
    }

    public function rememberFinancialAccount(AiConversation $conversation, array $toolResult): void
    {
        $accountId = $toolResult['financial_account_id'] ?? null;

        if (! is_string($accountId) || ! Str::isUuid($accountId)) {
            return;
        }

        $account = FinancialAccount::query()->find($accountId);

        $this->remember($conversation, 'financial_account', [
            'id' => $accountId,
            'name' => $toolResult['name'] ?? $account?->name,
        ]);
    }

    public function rememberPdvRegister(AiConversation $conversation, array $toolResult): void
    {
        $registerId = $toolResult['pdv_register_id'] ?? null;

        if (! is_string($registerId) || ! Str::isUuid($registerId)) {
            return;
        }

        $register = PdvRegister::query()->find($registerId);

        $this->remember($conversation, 'pdv_register', [
            'id' => $registerId,
            'name' => $toolResult['name'] ?? $register?->name,
        ]);
    }

    public function rememberPdvScale(AiConversation $conversation, array $toolResult): void
    {
        $scaleId = $toolResult['pdv_scale_id'] ?? null;

        if (! is_string($scaleId) || ! Str::isUuid($scaleId)) {
            return;
        }

        $scale = PdvScale::query()->find($scaleId);

        $this->remember($conversation, 'pdv_scale', [
            'id' => $scaleId,
            'name' => $toolResult['name'] ?? $scale?->name,
        ]);
    }

    public function rememberStatusDefinition(AiConversation $conversation, array $toolResult): void
    {
        $statusId = $toolResult['status_definition_id'] ?? null;

        if (! is_string($statusId) || ! Str::isUuid($statusId)) {
            return;
        }

        $status = StatusDefinition::query()->find($statusId);

        $this->remember($conversation, 'status_definition', [
            'id' => $statusId,
            'label' => $toolResult['label'] ?? $status?->label,
            'key' => $toolResult['key'] ?? $status?->key,
        ]);
    }

    public function rememberCustomField(AiConversation $conversation, array $toolResult): void
    {
        $fieldId = $toolResult['custom_field_id'] ?? null;

        if (! is_string($fieldId) || ! Str::isUuid($fieldId)) {
            return;
        }

        $field = CustomFieldDefinition::query()->find($fieldId);

        $this->remember($conversation, 'custom_field', [
            'id' => $fieldId,
            'label' => $toolResult['label'] ?? $field?->label,
            'key' => $toolResult['key'] ?? $field?->key,
        ]);
    }

    public function rememberProductFromLookup(AiConversation $conversation, mixed $toolResult): void
    {
        if (is_string($toolResult)) {
            $decoded = json_decode($toolResult, true);
        } elseif (is_array($toolResult)) {
            $decoded = $toolResult;
        } else {
            return;
        }

        if (! is_array($decoded)) {
            return;
        }

        $products = $decoded['products'] ?? [];

        if (! is_array($products) || count($products) !== 1) {
            return;
        }

        $product = $products[0];

        if (! is_array($product) || ! is_string($product['id'] ?? null) || ! Str::isUuid($product['id'])) {
            return;
        }

        $this->remember($conversation, 'product', [
            'id' => $product['id'],
            'name' => $product['name'] ?? null,
            'sku' => $product['sku'] ?? null,
        ]);
    }

    public function rememberServiceFromLookup(AiConversation $conversation, mixed $toolResult): void
    {
        if (is_string($toolResult)) {
            $decoded = json_decode($toolResult, true);
        } elseif (is_array($toolResult)) {
            $decoded = $toolResult;
        } else {
            return;
        }

        if (! is_array($decoded)) {
            return;
        }

        $services = $decoded['services'] ?? [];

        if (! is_array($services) || count($services) !== 1) {
            return;
        }

        $service = $services[0];

        if (! is_array($service) || ! is_string($service['id'] ?? null) || ! Str::isUuid($service['id'])) {
            return;
        }

        $this->remember($conversation, 'service', [
            'id' => $service['id'],
            'name' => $service['name'] ?? null,
            'sku' => $service['sku'] ?? null,
        ]);
    }

    public function rememberServiceActivityFromLookup(AiConversation $conversation, mixed $toolResult): void
    {
        if (is_string($toolResult)) {
            $decoded = json_decode($toolResult, true);
        } elseif (is_array($toolResult)) {
            $decoded = $toolResult;
        } else {
            return;
        }

        if (! is_array($decoded)) {
            return;
        }

        $activities = $decoded['activities'] ?? [];

        if (! is_array($activities) || count($activities) !== 1) {
            return;
        }

        $activity = $activities[0];

        if (! is_array($activity) || ! is_string($activity['id'] ?? null) || ! Str::isUuid($activity['id'])) {
            return;
        }

        $this->remember($conversation, 'service_activity', [
            'id' => $activity['id'],
            'description' => $activity['description'] ?? null,
            'service_code' => $activity['service_code'] ?? null,
        ]);
    }

    public function rememberProductLabel(AiConversation $conversation, array $toolResult): void
    {
        $label = $toolResult['label'] ?? null;
        $id = is_array($label) ? ($label['id'] ?? null) : ($toolResult['label_id'] ?? $toolResult['deleted_id'] ?? null);

        if (! is_string($id) || ! Str::isUuid($id)) {
            return;
        }

        if (isset($toolResult['deleted_id'])) {
            return;
        }

        $model = is_array($label) ? null : ProductLabel::query()->find($id);

        $this->remember($conversation, 'product_label', [
            'id' => $id,
            'name' => is_array($label) ? ($label['name'] ?? null) : $model?->name,
        ]);
    }

    public function rememberBranchFromLookup(AiConversation $conversation, mixed $toolResult): void
    {
        if (is_string($toolResult)) {
            $decoded = json_decode($toolResult, true);
        } elseif (is_array($toolResult)) {
            $decoded = $toolResult;
        } else {
            return;
        }

        if (! is_array($decoded)) {
            return;
        }

        $branches = $decoded['branches'] ?? [];

        if (! is_array($branches) || count($branches) !== 1) {
            return;
        }

        $branch = $branches[0];

        if (! is_array($branch) || ! is_string($branch['id'] ?? null) || ! Str::isUuid($branch['id'])) {
            return;
        }

        $this->remember($conversation, 'branch', [
            'id' => $branch['id'],
            'name' => $branch['name'] ?? null,
            'document' => $branch['document'] ?? null,
        ]);
    }

    public function rememberWarehouseFromLookup(AiConversation $conversation, mixed $toolResult): void
    {
        if (is_string($toolResult)) {
            $decoded = json_decode($toolResult, true);
        } elseif (is_array($toolResult)) {
            $decoded = $toolResult;
        } else {
            return;
        }

        if (! is_array($decoded)) {
            return;
        }

        $warehouses = $decoded['warehouses'] ?? [];

        if (! is_array($warehouses) || count($warehouses) !== 1) {
            return;
        }

        $warehouse = $warehouses[0];

        if (! is_array($warehouse) || ! is_string($warehouse['id'] ?? null) || ! Str::isUuid($warehouse['id'])) {
            return;
        }

        $this->remember($conversation, 'warehouse', [
            'id' => $warehouse['id'],
            'name' => $warehouse['name'] ?? null,
            'code' => $warehouse['code'] ?? null,
        ]);
    }

    public function rememberPartnerFromLookup(AiConversation $conversation, mixed $toolResult): void
    {
        if (is_string($toolResult)) {
            $decoded = json_decode($toolResult, true);
        } elseif (is_array($toolResult)) {
            $decoded = $toolResult;
        } else {
            return;
        }

        if (! is_array($decoded)) {
            return;
        }

        $partners = $decoded['partners'] ?? [];

        if (! is_array($partners) || count($partners) !== 1) {
            return;
        }

        $partner = $partners[0];

        if (! is_array($partner) || ! is_string($partner['id'] ?? null) || ! Str::isUuid($partner['id'])) {
            return;
        }

        $this->remember($conversation, 'partner', [
            'id' => $partner['id'],
            'name' => $partner['name'] ?? $partner['legal_name'] ?? null,
            'document' => $partner['document'] ?? null,
        ]);
    }

    /**
     * Memória genérica: tools que devolvem `remember: {type, entity: {id, ...}}` têm o registro lembrado na
     * conversa, sem precisar de um método remember* por entidade.
     *
     * @param  array<string, mixed>  $result
     */
    public function rememberFromToolResult(AiConversation $conversation, array $result): void
    {
        $remember = $result['remember'] ?? null;

        if (! is_array($remember) || ! is_string($remember['type'] ?? null) || ! is_array($remember['entity'] ?? null)) {
            return;
        }

        if (! is_string($remember['entity']['id'] ?? null) || $remember['entity']['id'] === '') {
            return;
        }

        $this->remember($conversation, $remember['type'], $remember['entity']);
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    public function remember(AiConversation $conversation, string $type, array $entity): void
    {
        $context = is_array($conversation->context) ? $conversation->context : [];
        $entities = is_array($context['entities'] ?? null) ? $context['entities'] : [];

        $entities[$type] = [
            ...$entity,
            'updated_at' => now()->toIso8601String(),
        ];

        $context['entities'] = $entities;
        $conversation->update(['context' => $context]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillPartnerIdInArguments(?array $conversationContext, array $arguments): array
    {
        $partnerId = (string) ($arguments['partner_id'] ?? '');

        if ($partnerId !== '' && Str::isUuid($partnerId) && Partner::query()->find($partnerId)) {
            return $arguments;
        }

        $storedId = $this->partnerId($conversationContext);

        if ($storedId) {
            $arguments['partner_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillProductIdInArguments(?array $conversationContext, array $arguments): array
    {
        $productId = (string) ($arguments['product_id'] ?? '');

        if ($productId !== '' && Str::isUuid($productId) && Product::query()->find($productId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'product')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['product_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillServiceIdInArguments(?array $conversationContext, array $arguments): array
    {
        $serviceId = (string) ($arguments['service_id'] ?? '');

        if ($serviceId !== '' && Str::isUuid($serviceId) && Product::query()->catalogServices()->find($serviceId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'service')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['service_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillServiceActivityIdInArguments(?array $conversationContext, array $arguments): array
    {
        $activityId = (string) ($arguments['service_activity_id'] ?? '');

        if ($activityId !== '' && Str::isUuid($activityId) && ServiceActivity::query()->find($activityId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'service_activity')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['service_activity_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillPriceTableIdInArguments(?array $conversationContext, array $arguments): array
    {
        $tableId = (string) ($arguments['price_table_id'] ?? '');

        if ($tableId !== '' && Str::isUuid($tableId) && PriceTable::query()->find($tableId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'price_table')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['price_table_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillBranchIdInArguments(?array $conversationContext, array $arguments): array
    {
        $branchId = (string) ($arguments['branch_id'] ?? '');

        if ($branchId !== '' && Str::isUuid($branchId) && Branch::query()->find($branchId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'branch')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['branch_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillWarehouseIdInArguments(?array $conversationContext, array $arguments): array
    {
        $warehouseId = (string) ($arguments['warehouse_id'] ?? '');

        if ($warehouseId !== '' && Str::isUuid($warehouseId) && Warehouse::query()->find($warehouseId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'warehouse')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['warehouse_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillChartOfAccountIdInArguments(?array $conversationContext, array $arguments): array
    {
        $accountId = (string) ($arguments['chart_of_account_id'] ?? '');

        if ($accountId !== '' && Str::isUuid($accountId) && ChartOfAccount::query()->find($accountId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'chart_of_account')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['chart_of_account_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillCostCenterIdInArguments(?array $conversationContext, array $arguments): array
    {
        $centerId = (string) ($arguments['cost_center_id'] ?? '');

        if ($centerId !== '' && Str::isUuid($centerId) && CostCenter::query()->find($centerId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'cost_center')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['cost_center_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillPaymentMethodIdInArguments(?array $conversationContext, array $arguments): array
    {
        $methodId = (string) ($arguments['payment_method_id'] ?? '');

        if ($methodId !== '' && Str::isUuid($methodId) && PaymentMethod::query()->find($methodId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'payment_method')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['payment_method_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillFinancialAccountIdInArguments(?array $conversationContext, array $arguments): array
    {
        $accountId = (string) ($arguments['financial_account_id'] ?? '');

        if ($accountId !== '' && Str::isUuid($accountId) && FinancialAccount::query()->find($accountId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'financial_account')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['financial_account_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillTaxGroupIdInArguments(?array $conversationContext, array $arguments): array
    {
        $taxGroupId = (string) ($arguments['tax_group_id'] ?? '');

        if ($taxGroupId !== '' && Str::isUuid($taxGroupId) && TaxGroup::query()->find($taxGroupId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'tax_group')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['tax_group_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillNcmIdInArguments(?array $conversationContext, array $arguments): array
    {
        $ncmId = (string) ($arguments['ncm_id'] ?? '');

        if ($ncmId !== '' && Str::isUuid($ncmId) && Ncm::query()->find($ncmId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'ncm')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['ncm_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillOperationNatureIdInArguments(?array $conversationContext, array $arguments): array
    {
        $natureId = (string) ($arguments['operation_nature_id'] ?? '');

        if ($natureId !== '' && Str::isUuid($natureId) && OperationNature::query()->find($natureId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'operation_nature')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['operation_nature_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillInterstateRateIdInArguments(?array $conversationContext, array $arguments): array
    {
        $rateId = (string) ($arguments['interstate_rate_id'] ?? '');

        if ($rateId !== '' && Str::isUuid($rateId) && FiscalInterstateRate::query()->find($rateId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'interstate_rate')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['interstate_rate_id'] = $storedId;
        }

        return $arguments;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function fillContractTemplateIdInArguments(?array $conversationContext, array $arguments): array
    {
        $templateId = (string) ($arguments['contract_template_id'] ?? '');

        if ($templateId !== '' && Str::isUuid($templateId) && ContractTemplate::query()->find($templateId)) {
            return $arguments;
        }

        $storedId = $this->get($conversationContext, 'contract_template')['id'] ?? null;

        if (is_string($storedId) && Str::isUuid($storedId)) {
            $arguments['contract_template_id'] = $storedId;
        }

        return $arguments;
    }
}
