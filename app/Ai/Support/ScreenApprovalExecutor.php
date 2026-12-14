<?php

namespace App\Ai\Support;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\CopilotCapabilityRegistry;
use App\Ai\Support\Files\UploadedFileReader;
use App\Ai\Tools\Branches\CreateBranchTool;
use App\Ai\Tools\Branches\DeleteBranchTool;
use App\Ai\Tools\Branches\UpdateBranchTool;
use App\Ai\Tools\ChartOfAccounts\DeleteChartOfAccountTool;
use App\Ai\Tools\Cockpit\ImportUploadedFileTool;
use App\Ai\Tools\ContractTemplates\CreateContractTemplateTool;
use App\Ai\Tools\ContractTemplates\DeleteContractTemplateTool;
use App\Ai\Tools\ContractTemplates\UpdateContractTemplateTool;
use App\Ai\Tools\CustomFields\DeleteCustomFieldTool;
use App\Ai\Tools\FinancialAccounts\DeleteFinancialAccountTool;
use App\Ai\Tools\FinancialSettlements\ReverseFinancialSettlementTool;
use App\Ai\Tools\FinancialTitles\CancelFinancialTitleTool;
use App\Ai\Tools\FinancialTitles\CreateFinancialTitleTool;
use App\Ai\Tools\FinancialTitles\SettleFinancialTitleTool;
use App\Ai\Tools\FinancialTitles\UpdateFinancialTitleTool;
use App\Ai\Tools\FiscalRejection\ProposeRetransmitFiscalDocumentTool;
use App\Ai\Tools\FormRequiredFields\SetFormRequiredFieldTool;
use App\Ai\Tools\InterstateRates\CreateInterstateRateTool;
use App\Ai\Tools\InterstateRates\DeleteInterstateRateTool;
use App\Ai\Tools\InterstateRates\SyncInterstateRatesTool;
use App\Ai\Tools\InterstateRates\UpdateInterstateRateTool;
use App\Ai\Tools\Lookups\DeleteLookupTool;
use App\Ai\Tools\Ncms\CreateNcmTool;
use App\Ai\Tools\Ncms\DeleteNcmTool;
use App\Ai\Tools\Ncms\SyncNcmsTool;
use App\Ai\Tools\Ncms\UpdateNcmTool;
use App\Ai\Tools\OperationNatures\CreateOperationNatureTool;
use App\Ai\Tools\OperationNatures\DeleteOperationNatureTool;
use App\Ai\Tools\OperationNatures\UpdateOperationNatureTool;
use App\Ai\Tools\PaymentMethods\DeletePaymentMethodTool;
use App\Ai\Tools\PdvRegisters\DeletePdvRegisterTool;
use App\Ai\Tools\PdvScales\DeletePdvScaleChannelTool;
use App\Ai\Tools\PdvScales\DeletePdvScaleTool;
use App\Ai\Tools\PdvSettings\UpdatePdvSettingsTool;
use App\Ai\Tools\PriceTables\CreatePriceTableTool;
use App\Ai\Tools\PriceTables\DeletePriceTableTool;
use App\Ai\Tools\PriceTables\UpdatePriceTableTool;
use App\Ai\Tools\PriceTables\UpsertPriceTableItemsTool;
use App\Ai\Tools\Products\CreateProductTool;
use App\Ai\Tools\Products\DeleteProductTool;
use App\Ai\Tools\Products\UpdateProductTool;
use App\Ai\Tools\ProductUnits\DeleteProductUnitTool;
use App\Ai\Tools\ServiceActivities\CreateServiceActivityTool;
use App\Ai\Tools\ServiceActivities\DeleteServiceActivityTool;
use App\Ai\Tools\ServiceActivities\UpdateServiceActivityTool;
use App\Ai\Tools\Services\CreateServiceTool;
use App\Ai\Tools\Services\DeleteServiceTool;
use App\Ai\Tools\Services\UpdateServiceTool;
use App\Ai\Tools\StatusDefinitions\DeleteStatusDefinitionTool;
use App\Ai\Tools\TaxGroups\CreateTaxGroupTool;
use App\Ai\Tools\TaxGroups\DeleteTaxGroupTool;
use App\Ai\Tools\TaxGroups\UpdateTaxGroupRulesTool;
use App\Ai\Tools\TaxGroups\UpdateTaxGroupTool;
use App\Ai\Tools\Warehouses\CreateWarehouseTool;
use App\Ai\Tools\Warehouses\DeleteWarehouseTool;
use App\Ai\Tools\Warehouses\UpdateWarehouseTool;
use App\Models\User;
use App\Services\Commercial\PriceTableService;
use App\Services\Financial\FinancialTitleService;
use App\Services\Financial\SettlementService;
use App\Services\Fiscal\FiscalCatalogSyncService;
use App\Services\Fiscal\FiscalDocumentService;
use App\Services\Fiscal\NcmSyncService;
use App\Services\Fiscal\TaxGroupRulesService;
use App\Services\Form\FormRequiredFieldService;
use App\Services\Integrations\BrasilApiNcmService;
use App\Services\Organization\BranchService;
use App\Services\Platform\DataImportService;
use App\Services\Platform\PdvSettingService;
use App\Services\Product\ProductService;
use InvalidArgumentException;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Tools\Request;

class ScreenApprovalExecutor
{
    public function __construct(
        private readonly PartnerApprovalExecutor $partnerExecutor,
    ) {}

    public function execute(array $approval, AiAssistantContext $context): array
    {
        $tool = $this->normalizeToolName($approval['tool'] ?? '');

        if (in_array($tool, ['create_partner', 'update_partner', 'delete_partner'], true)) {
            return $this->partnerExecutor->execute($approval, $context);
        }

        $arguments = $approval['arguments'] ?? [];
        $request = new Request($arguments, $approval['id'] ?? null);

        $resultJson = match ($tool) {
            'create_product' => (new CreateProductTool(
                app(ProductPayloadValidator::class),
                app(ProductLookupResolver::class),
                app(ProductService::class),
            ))->handle($request),
            'update_product' => (new UpdateProductTool(
                $context,
                app(ProductPayloadValidator::class),
                app(ProductLookupResolver::class),
                app(ProductService::class),
            ))->handle($request),
            'delete_product' => (new DeleteProductTool($context))->handle($request),
            'create_service' => (new CreateServiceTool(
                app(ServicePayloadValidator::class),
                app(ServiceLookupResolver::class),
                app(ProductService::class),
            ))->handle($request),
            'update_service' => (new UpdateServiceTool(
                $context,
                app(ServicePayloadValidator::class),
                app(ServiceLookupResolver::class),
                app(ProductService::class),
            ))->handle($request),
            'delete_service' => (new DeleteServiceTool($context))->handle($request),
            'create_service_activity' => (new CreateServiceActivityTool(
                app(ServiceActivityPayloadValidator::class),
            ))->handle($request),
            'update_service_activity' => (new UpdateServiceActivityTool(
                $context,
                app(ServiceActivityPayloadValidator::class),
            ))->handle($request),
            'delete_service_activity' => (new DeleteServiceActivityTool($context))->handle($request),
            'delete_product_unit' => (new DeleteProductUnitTool($context))->handle($request),
            'delete_lookup' => (new DeleteLookupTool($context))->handle($request),
            'create_price_table' => (new CreatePriceTableTool(
                app(PriceTablePayloadValidator::class),
                app(PriceTableService::class),
            ))->handle($request),
            'update_price_table' => (new UpdatePriceTableTool(
                $context,
                app(PriceTablePayloadValidator::class),
                app(PriceTableService::class),
            ))->handle($request),
            'upsert_price_table_items' => (new UpsertPriceTableItemsTool(
                $context,
                app(PriceTableService::class),
            ))->handle($request),
            'delete_price_table' => (new DeletePriceTableTool($context))->handle($request),
            'create_branch' => (new CreateBranchTool(
                app(BranchPayloadValidator::class),
                app(BranchService::class),
            ))->handle($request),
            'update_branch' => (new UpdateBranchTool(
                $context,
                app(BranchPayloadValidator::class),
                app(BranchService::class),
            ))->handle($request),
            'delete_branch' => (new DeleteBranchTool($context))->handle($request),
            'create_warehouse' => (new CreateWarehouseTool(
                app(WarehousePayloadValidator::class),
                app(WarehouseLookupResolver::class),
            ))->handle($request),
            'update_warehouse' => (new UpdateWarehouseTool(
                $context,
                app(WarehousePayloadValidator::class),
                app(WarehouseLookupResolver::class),
            ))->handle($request),
            'delete_warehouse' => (new DeleteWarehouseTool($context))->handle($request),
            'delete_chart_of_account' => (new DeleteChartOfAccountTool($context))->handle($request),
            'delete_payment_method' => (new DeletePaymentMethodTool($context))->handle($request),
            'delete_financial_account' => (new DeleteFinancialAccountTool($context))->handle($request),
            'delete_pdv_register' => (new DeletePdvRegisterTool($context))->handle($request),
            'delete_pdv_scale' => (new DeletePdvScaleTool($context))->handle($request),
            'delete_pdv_scale_channel' => (new DeletePdvScaleChannelTool)->handle($request),
            'delete_status_definition' => (new DeleteStatusDefinitionTool($context))->handle($request),
            'delete_custom_field' => (new DeleteCustomFieldTool($context))->handle($request),
            'update_pdv_settings' => (new UpdatePdvSettingsTool(app(PdvSettingService::class)))->handle($request),
            'set_form_required_field' => (new SetFormRequiredFieldTool(
                app(FormRequiredFieldService::class),
                $context,
            ))->handle($request),
            'create_tax_group' => (new CreateTaxGroupTool(
                app(TaxGroupPayloadValidator::class),
                app(TaxGroupRulesService::class),
            ))->handle($request),
            'update_tax_group' => (new UpdateTaxGroupTool(
                $context,
                app(TaxGroupPayloadValidator::class),
                app(TaxGroupRulesService::class),
            ))->handle($request),
            'update_tax_group_rules' => (new UpdateTaxGroupRulesTool(
                $context,
                app(TaxGroupPayloadValidator::class),
                app(TaxGroupRulesService::class),
            ))->handle($request),
            'delete_tax_group' => (new DeleteTaxGroupTool($context))->handle($request),
            'create_ncm' => (new CreateNcmTool(
                app(NcmPayloadValidator::class),
                app(BrasilApiNcmService::class),
            ))->handle($request),
            'update_ncm' => (new UpdateNcmTool(
                $context,
                app(NcmPayloadValidator::class),
            ))->handle($request),
            'delete_ncm' => (new DeleteNcmTool($context))->handle($request),
            'sync_ncms' => (new SyncNcmsTool(
                app(NcmSyncService::class),
            ))->handle($request),
            'create_operation_nature' => (new CreateOperationNatureTool(
                app(OperationNaturePayloadValidator::class),
            ))->handle($request),
            'update_operation_nature' => (new UpdateOperationNatureTool(
                $context,
                app(OperationNaturePayloadValidator::class),
            ))->handle($request),
            'delete_operation_nature' => (new DeleteOperationNatureTool($context))->handle($request),
            'create_interstate_rate' => (new CreateInterstateRateTool(
                app(FiscalInterstateRatePayloadValidator::class),
            ))->handle($request),
            'update_interstate_rate' => (new UpdateInterstateRateTool(
                $context,
                app(FiscalInterstateRatePayloadValidator::class),
            ))->handle($request),
            'delete_interstate_rate' => (new DeleteInterstateRateTool($context))->handle($request),
            'sync_interstate_rates' => (new SyncInterstateRatesTool(
                app(FiscalCatalogSyncService::class),
            ))->handle($request),
            'create_contract_template' => (new CreateContractTemplateTool(
                app(ContractTemplatePayloadValidator::class),
            ))->handle($request),
            'update_contract_template' => (new UpdateContractTemplateTool(
                $context,
                app(ContractTemplatePayloadValidator::class),
            ))->handle($request),
            'delete_contract_template' => (new DeleteContractTemplateTool($context))->handle($request),
            'create_financial_title' => (new CreateFinancialTitleTool(
                $context,
                app(FinancialTitleService::class),
            ))->handle($request),
            'update_financial_title' => (new UpdateFinancialTitleTool(
                $context,
                app(FinancialTitleService::class),
            ))->handle($request),
            'cancel_financial_title' => (new CancelFinancialTitleTool($context))->handle($request),
            'settle_financial_title' => (new SettleFinancialTitleTool(
                $context,
                app(SettlementService::class),
            ))->handle($request),
            'reverse_financial_settlement' => (new ReverseFinancialSettlementTool(
                $context,
                app(SettlementService::class),
            ))->handle($request),
            'propose_retransmit_fiscal_document' => (new ProposeRetransmitFiscalDocumentTool(
                $context,
                app(FiscalDocumentService::class),
            ))->handle($request),
            'import_uploaded_file' => (new ImportUploadedFileTool(
                $context,
                app(UploadedFileReader::class),
                app(DataImportService::class),
            ))->handle($request),
            default => $this->executeFromAgentTools($approval, $context, $request),
        };

        $decoded = json_decode((string) $resultJson, true);

        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Resposta inválida da tool.');
        }

        return $decoded;
    }

    /**
     * Executa a tool aprovada procurando-a entre as tools do próprio agente que a pediu, em vez de
     * depender de uma entrada fixa no match acima. Assim, tools novas com aprovação funcionam sem
     * edição manual aqui.
     *
     * @param  array<string, mixed>  $approval
     */
    private function executeFromAgentTools(array $approval, AiAssistantContext $context, Request $request): string
    {
        $toolName = (string) ($approval['tool'] ?? '');
        $user = auth()->user();
        $registry = app(ScreenAgentRegistry::class);

        $approvedBy = $approval['agent_key'] ?? null;

        // A aprovação executa no agente que a pediu; tools genéricas têm o mesmo nome em várias telas,
        // então cair para outro agente gravaria na entidade errada. O fallback só vale para aprovações antigas.
        $candidateKeys = is_string($approvedBy) && $approvedBy !== ''
            ? [$approvedBy]
            : array_values(array_unique(array_filter([
                $context->context['delegated_agent'] ?? null,
                $context->screenAgentKey(),
            ], fn ($key) => is_string($key) && $key !== '')));

        if ($user instanceof User && is_string($approval['capability'] ?? null)) {
            $result = $this->executeFromCapabilityTools($approval, $context, $request, $user, $toolName);

            if ($result !== null) {
                return $result;
            }
        }

        foreach ($candidateKeys as $agentKey) {
            if (! $user instanceof User || ! array_key_exists($agentKey, $registry->all()) || ! $registry->isAvailableForCompany($agentKey)) {
                continue;
            }

            $agent = $registry->get($agentKey)->makeAgent($user, $context, []);

            if (! $agent instanceof HasTools) {
                continue;
            }

            foreach ($agent->tools() as $tool) {
                if (class_basename($tool) === $toolName && method_exists($tool, 'handle')) {
                    return (string) $tool->handle($request);
                }
            }
        }

        return json_encode([
            'error' => 'Esta ação não pode mais ser executada: o assistente que a propôs não está disponível para você ou para a empresa.',
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Tools acrescentadas por uma ferramenta do copiloto (ex.: correções do Auditar). Revalida a disponibilidade
     * da ferramenta para o usuário; a própria tool confere permissão e dados de novo ao executar.
     *
     * @param  array<string, mixed>  $approval
     */
    private function executeFromCapabilityTools(array $approval, AiAssistantContext $context, Request $request, User $user, string $toolName): ?string
    {
        $registry = app(CopilotCapabilityRegistry::class);
        $capability = $registry->find((string) $approval['capability']);

        if ($capability === null || ! $registry->availabilityFor($capability, $user, $context)->available) {
            return null;
        }

        $input = is_array($approval['capability_input'] ?? null) ? $approval['capability_input'] : [];

        foreach ($capability->tools($user, CapabilityScope::fromContext($context), $input) as $tool) {
            if (class_basename($tool) === $toolName && method_exists($tool, 'handle')) {
                return (string) $tool->handle($request);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    public function resultMessage(array $result, string $tool): string
    {
        if (isset($result['error']) && is_string($result['error'])) {
            $reasons = collect($result['errors'] ?? [])->filter(fn ($reason) => is_string($reason) && $reason !== '')->unique()->values();

            return $reasons->isEmpty()
                ? $result['error']
                : $result['error'].PHP_EOL.$reasons->map(fn (string $reason) => '- '.$reason)->implode(PHP_EOL);
        }

        $name = $result['name'] ?? $result['code'] ?? 'registro';

        return match ($this->normalizeToolName($tool)) {
            'create_partner', 'update_partner', 'delete_partner' => $this->partnerExecutor->resultMessage($result, $tool),
            'create_product' => "Produto {$name} cadastrado com sucesso.",
            'update_product' => "Produto {$name} atualizado com sucesso.",
            'delete_product' => "Produto {$name} excluído com sucesso.",
            'create_service' => "Serviço {$name} cadastrado com sucesso.",
            'update_service' => "Serviço {$name} atualizado com sucesso.",
            'delete_service' => "Serviço {$name} excluído com sucesso.",
            'create_service_activity' => "Atividade {$name} cadastrada com sucesso.",
            'update_service_activity' => "Atividade {$name} atualizada com sucesso.",
            'delete_service_activity' => "Atividade {$name} excluída com sucesso.",
            'delete_product_unit' => "Unidade {$name} excluída com sucesso.",
            'delete_lookup' => "Registro {$name} excluído com sucesso.",
            'create_price_table' => "Tabela {$name} criada com sucesso.",
            'update_price_table' => "Tabela {$name} atualizada com sucesso.",
            'upsert_price_table_items' => "Preços atualizados na tabela {$name}.",
            'delete_price_table' => "Tabela {$name} excluída com sucesso.",
            'create_branch' => "Filial {$name} cadastrada com sucesso.",
            'update_branch' => "Filial {$name} atualizada com sucesso.",
            'delete_branch' => "Filial {$name} excluída com sucesso.",
            'create_warehouse' => "Depósito {$name} cadastrado com sucesso.",
            'update_warehouse' => "Depósito {$name} atualizado com sucesso.",
            'delete_warehouse' => "Depósito {$name} excluído com sucesso.",
            'delete_chart_of_account' => "Conta contábil {$name} excluída com sucesso.",
            'delete_payment_method' => "Forma de pagamento {$name} excluída com sucesso.",
            'delete_financial_account' => "Conta financeira {$name} excluída com sucesso.",
            'delete_pdv_register' => "Caixa PDV {$name} excluído com sucesso.",
            'delete_pdv_scale' => "Balança {$name} excluída com sucesso.",
            'delete_pdv_scale_channel' => 'Canal de balança removido com sucesso.',
            'delete_status_definition' => "Situação {$name} excluída com sucesso.",
            'delete_custom_field' => "Campo extra {$name} excluído com sucesso.",
            'update_pdv_settings' => 'Configurações PDV salvas com sucesso.',
            'set_form_required_field' => 'Campo obrigatório atualizado com sucesso.',
            'create_tax_group' => "Tributação {$name} cadastrada com sucesso.",
            'update_tax_group' => "Tributação {$name} atualizada com sucesso.",
            'update_tax_group_rules' => "Regras da tributação {$name} salvas com sucesso.",
            'delete_tax_group' => "Tributação {$name} excluída com sucesso.",
            'create_ncm' => "NCM {$name} cadastrado com sucesso.",
            'update_ncm' => "NCM {$name} atualizado com sucesso.",
            'delete_ncm' => "NCM {$name} excluído com sucesso.",
            'sync_ncms' => $result['message'] ?? 'Sincronização de NCMs concluída.',
            'create_operation_nature' => "Natureza {$name} cadastrada com sucesso.",
            'update_operation_nature' => "Natureza {$name} atualizada com sucesso.",
            'delete_operation_nature' => "Natureza {$name} excluída com sucesso.",
            'create_interstate_rate' => 'Alíquota interestadual cadastrada com sucesso.',
            'update_interstate_rate' => 'Alíquota interestadual atualizada com sucesso.',
            'delete_interstate_rate' => 'Alíquota interestadual excluída com sucesso.',
            'sync_interstate_rates' => $result['message'] ?? 'Sincronização de alíquotas interestaduais concluída.',
            'create_contract_template' => "Modelo de contrato {$name} cadastrado com sucesso.",
            'update_contract_template' => "Modelo de contrato {$name} atualizado com sucesso.",
            'delete_contract_template' => "Modelo de contrato {$name} excluído com sucesso.",
            'create_financial_title' => 'Título financeiro criado com sucesso.',
            'update_financial_title' => 'Título financeiro atualizado com sucesso.',
            'cancel_financial_title' => 'Título financeiro cancelado com sucesso.',
            'settle_financial_title' => 'Baixa registrada com sucesso.',
            'reverse_financial_settlement' => 'Baixa estornada com sucesso.',
            'propose_retransmit_fiscal_document' => $result['status_message'] ?? 'NF-e retransmitida à SEFAZ.',
            'import_uploaded_file' => $result['message'] ?? 'Importação concluída.',
            default => is_string($result['message'] ?? null) ? $result['message'] : 'Ação concluída com sucesso.',
        };
    }

    public function normalizeToolName(string $tool): string
    {
        return match ($tool) {
            'CreatePartnerTool' => 'create_partner',
            'ImportUploadedFileTool' => 'import_uploaded_file',
            'UpdatePartnerTool' => 'update_partner',
            'DeletePartnerTool' => 'delete_partner',
            'CreateProductTool' => 'create_product',
            'UpdateProductTool' => 'update_product',
            'DeleteProductTool' => 'delete_product',
            'CreateServiceTool' => 'create_service',
            'UpdateServiceTool' => 'update_service',
            'DeleteServiceTool' => 'delete_service',
            'CreateServiceActivityTool' => 'create_service_activity',
            'UpdateServiceActivityTool' => 'update_service_activity',
            'DeleteServiceActivityTool' => 'delete_service_activity',
            'DeleteProductUnitTool' => 'delete_product_unit',
            'DeleteLookupTool' => 'delete_lookup',
            'CreatePriceTableTool' => 'create_price_table',
            'UpdatePriceTableTool' => 'update_price_table',
            'UpsertPriceTableItemsTool' => 'upsert_price_table_items',
            'DeletePriceTableTool' => 'delete_price_table',
            'CreateBranchTool' => 'create_branch',
            'UpdateBranchTool' => 'update_branch',
            'DeleteBranchTool' => 'delete_branch',
            'CreateWarehouseTool' => 'create_warehouse',
            'UpdateWarehouseTool' => 'update_warehouse',
            'DeleteWarehouseTool' => 'delete_warehouse',
            'DeleteChartOfAccountTool' => 'delete_chart_of_account',
            'DeletePaymentMethodTool' => 'delete_payment_method',
            'DeleteFinancialAccountTool' => 'delete_financial_account',
            'DeletePdvRegisterTool' => 'delete_pdv_register',
            'DeletePdvScaleTool' => 'delete_pdv_scale',
            'DeletePdvScaleChannelTool' => 'delete_pdv_scale_channel',
            'DeleteStatusDefinitionTool' => 'delete_status_definition',
            'DeleteCustomFieldTool' => 'delete_custom_field',
            'UpdatePdvSettingsTool' => 'update_pdv_settings',
            'SetFormRequiredFieldTool' => 'set_form_required_field',
            'CreateTaxGroupTool' => 'create_tax_group',
            'UpdateTaxGroupTool' => 'update_tax_group',
            'UpdateTaxGroupRulesTool' => 'update_tax_group_rules',
            'DeleteTaxGroupTool' => 'delete_tax_group',
            'CreateNcmTool' => 'create_ncm',
            'UpdateNcmTool' => 'update_ncm',
            'DeleteNcmTool' => 'delete_ncm',
            'SyncNcmsTool' => 'sync_ncms',
            'CreateOperationNatureTool' => 'create_operation_nature',
            'UpdateOperationNatureTool' => 'update_operation_nature',
            'DeleteOperationNatureTool' => 'delete_operation_nature',
            'CreateInterstateRateTool' => 'create_interstate_rate',
            'UpdateInterstateRateTool' => 'update_interstate_rate',
            'DeleteInterstateRateTool' => 'delete_interstate_rate',
            'SyncInterstateRatesTool' => 'sync_interstate_rates',
            'CreateContractTemplateTool' => 'create_contract_template',
            'UpdateContractTemplateTool' => 'update_contract_template',
            'DeleteContractTemplateTool' => 'delete_contract_template',
            'CreateFinancialTitleTool' => 'create_financial_title',
            'UpdateFinancialTitleTool' => 'update_financial_title',
            'CancelFinancialTitleTool' => 'cancel_financial_title',
            'SettleFinancialTitleTool' => 'settle_financial_title',
            'ReverseFinancialSettlementTool' => 'reverse_financial_settlement',
            'ProposeRetransmitFiscalDocumentTool' => 'propose_retransmit_fiscal_document',
            default => $tool,
        };
    }

    public function isMutationTool(string $tool): bool
    {
        if (preg_match('/^(Create|Update|Delete|Cancel|Settle|Reverse|Upsert|Sync|Set|Import|Duplicate|Execute)[A-Z]\w*Tool$/', $tool) === 1) {
            return true;
        }

        return in_array($this->normalizeToolName($tool), [
            'create_partner', 'update_partner', 'delete_partner', 'import_uploaded_file',
            'create_product', 'update_product', 'delete_product',
            'create_service', 'update_service', 'delete_service',
            'create_service_activity', 'update_service_activity', 'delete_service_activity',
            'delete_product_unit', 'delete_lookup',
            'create_price_table', 'update_price_table', 'upsert_price_table_items', 'delete_price_table',
            'create_branch', 'update_branch', 'delete_branch',
            'create_warehouse', 'update_warehouse', 'delete_warehouse',
            'delete_chart_of_account', 'delete_payment_method', 'delete_financial_account',
            'delete_pdv_register', 'delete_pdv_scale', 'delete_pdv_scale_channel',
            'delete_status_definition', 'delete_custom_field',
            'update_pdv_settings', 'set_form_required_field',
            'create_tax_group', 'update_tax_group', 'update_tax_group_rules', 'delete_tax_group',
            'create_ncm', 'update_ncm', 'delete_ncm', 'sync_ncms',
            'create_operation_nature', 'update_operation_nature', 'delete_operation_nature',
            'create_interstate_rate', 'update_interstate_rate', 'delete_interstate_rate', 'sync_interstate_rates',
            'create_contract_template', 'update_contract_template', 'delete_contract_template',
            'create_financial_title', 'update_financial_title', 'cancel_financial_title',
            'settle_financial_title', 'reverse_financial_settlement',
            'propose_retransmit_fiscal_document',
        ], true);
    }
}
