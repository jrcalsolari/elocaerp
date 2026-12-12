<?php

namespace App\Ai\Catalog\Entities;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\LookupCepTool;
use App\Ai\Tools\LookupCnpjTool;
use App\Enums\EntityType;
use App\Http\Requests\Branch\StoreBranchRequest;
use App\Http\Requests\Branch\UpdateBranchRequest;
use App\Http\Requests\Settings\StoreCustomFieldRequest;
use App\Http\Requests\Settings\StorePdvRegisterRequest;
use App\Http\Requests\Settings\StoreStatusDefinitionRequest;
use App\Http\Requests\Settings\UpdateCustomFieldRequest;
use App\Http\Requests\Settings\UpdatePdvRegisterRequest;
use App\Http\Requests\Settings\UpdateStatusDefinitionRequest;
use App\Models\Branch;
use App\Models\CustomFieldDefinition;
use App\Models\FinancialAccount;
use App\Models\PdvRegister;
use App\Models\StatusDefinition;
use App\Services\Organization\BranchService;
use App\Support\Organization\LocationAccess;
use App\Support\Tql\BranchTqlFields;
use App\Support\Tql\CustomFieldDefinitionTqlFields;
use App\Support\Tql\PdvRegisterTqlFields;
use App\Support\Tql\StatusDefinitionTqlFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Telas de organização e configuração atendidas pelo copiloto genérico. Gravações com regra própria na tela
 * (service, acesso por filial, padrão único) usam os mesmos passos do controller pelos ganchos da spec.
 */
final class OrganizationEntitySpecs
{
    /**
     * @return list<EntityAgentSpec>
     */
    public static function all(): array
    {
        return [self::branches(), self::statuses(), self::customFields(), self::pdvRegisters()];
    }

    private static function branches(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'branches',
            label: 'filiais',
            entityLabel: 'filial',
            entityType: 'branch',
            route: 'branches.index',
            model: Branch::class,
            permissions: [
                'view' => 'branches.view',
                'create' => 'branches.create',
                'update' => 'branches.update',
                'delete' => 'branches.delete',
            ],
            fields: [
                'name' => 'Razão social',
                'trade_name' => 'Nome fantasia',
                'document' => 'CNPJ (único entre as filiais)',
                'email' => 'E-mail',
                'phone' => 'Telefone',
                'is_main' => 'Matriz (só uma filial é matriz)',
                'active' => 'Ativa (padrão true)',
                'address' => 'Endereço: objeto {zip_code, street, number, complement, district, city, state}; use LookupCepTool',
                'crt' => 'CRT: 1 Simples, 2 Simples excesso, 3 Normal, 4 MEI',
                'state_registration' => 'Inscrição estadual',
                'municipal_registration' => 'Inscrição municipal',
                'cnae' => 'CNAE principal',
            ],
            searchColumns: ['name', 'trade_name', 'document', 'email'],
            listColumns: ['name', 'trade_name', 'document', 'email', 'phone', 'is_main', 'active'],
            tqlFields: fn () => BranchTqlFields::definitions(),
            storeRequest: StoreBranchRequest::class,
            updateRequest: UpdateBranchRequest::class,
            routeParameter: 'branch',
            rules: [
                'Com CNPJ informado, use LookupCnpjTool para preencher razão social, fantasia e endereço.',
                'A matriz não pode ser excluída.',
                'Dados fiscais avançados (CSC, ambiente, horários de atendimento) são editados na própria tela.',
            ],
            description: 'Filiais (empresas/estabelecimentos) do tenant.',
            listFilter: true,
            creator: fn (array $data): Model => app(BranchService::class)->create($data),
            updater: function (Model $branch, array $data): Model {
                LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($branch->getKey());

                return app(BranchService::class)->update($branch, $data);
            },
            beforeDelete: function (Model $branch): ?string {
                LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($branch->getKey());

                return $branch->getAttribute('is_main') ? 'A filial matriz não pode ser excluída.' : null;
            },
            extraTools: fn (AiAssistantContext $context): array => [new LookupCnpjTool($context), new LookupCepTool($context)],
        );
    }

    private static function statuses(): EntityAgentSpec
    {
        $entityTypes = collect(EntityType::cases())->map(fn (EntityType $type) => "{$type->value} ({$type->label()})")->join(', ');

        return new EntityAgentSpec(
            key: 'statuses',
            label: 'situações',
            entityLabel: 'situação',
            entityType: 'status_definition',
            route: 'settings.statuses.index',
            model: StatusDefinition::class,
            permissions: [
                'view' => 'settings.statuses.view',
                'create' => 'settings.statuses.create',
                'update' => 'settings.statuses.update',
                'delete' => 'settings.statuses.delete',
            ],
            fields: [
                'entity_type' => "Módulo: {$entityTypes}",
                'key' => 'Chave técnica, única por módulo (ex.: em_analise)',
                'label' => 'Nome exibido',
                'color' => 'Cor: gray, green, red, amber, blue, indigo ou purple',
                'is_default' => 'Situação padrão do módulo (desmarca a anterior)',
                'is_active' => 'Ativa',
                'affects_stock' => 'Movimenta estoque',
                'affects_financial' => 'Gera efeito financeiro',
                'blocks_editing' => 'Bloqueia edição do documento',
                'show_in_listing' => 'Aparece na listagem',
                'sort_order' => 'Ordem de exibição',
            ],
            searchColumns: [],
            listColumns: ['entity_type', 'key', 'label', 'color', 'is_default', 'is_active', 'sort_order'],
            tqlFields: fn () => StatusDefinitionTqlFields::definitions(),
            storeRequest: StoreStatusDefinitionRequest::class,
            updateRequest: UpdateStatusDefinitionRequest::class,
            routeParameter: 'statusDefinition',
            displayColumn: 'label',
            rules: ['Módulo e chave não mudam depois de criados; para isso, crie uma situação nova.'],
            defaultSort: 'sort_order',
            description: 'Situações (status) personalizáveis de cada módulo: pedidos, locações, OS, chamados etc.',
            searchUsing: fn (Builder $query, string $search) => $query->search($search),
            creator: function (array $data): Model {
                if ($data['is_default'] ?? false) {
                    StatusDefinition::query()->where('entity_type', $data['entity_type'])->update(['is_default' => false]);
                }

                return StatusDefinition::query()->create($data);
            },
            updater: function (Model $status, array $data): Model {
                if ($data['is_default'] ?? false) {
                    StatusDefinition::query()
                        ->where('entity_type', $status->getAttribute('entity_type'))
                        ->whereKeyNot($status->getKey())
                        ->update(['is_default' => false]);
                }

                $status->update($data);

                return $status;
            },
        );
    }

    private static function customFields(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'custom-fields',
            label: 'campos extras',
            entityLabel: 'campo extra',
            entityType: 'custom_field',
            route: 'settings.custom-fields.index',
            model: CustomFieldDefinition::class,
            permissions: [
                'view' => 'settings.custom_fields.view',
                'create' => 'settings.custom_fields.create',
                'update' => 'settings.custom_fields.update',
                'delete' => 'settings.custom_fields.delete',
            ],
            fields: [
                'entity_type' => 'Cadastro onde o campo aparece (ex.: partner, product, financial_title)',
                'scope' => 'Recorte do cadastro; obrigatório para partner e financial_title',
                'key' => 'Chave técnica, única por cadastro e recorte',
                'label' => 'Nome exibido',
                'type' => 'Tipo: text, number, currency, date, boolean, select ou textarea',
                'group' => 'Grupo/aba onde aparece',
                'sort_order' => 'Ordem de exibição',
                'active' => 'Ativo (padrão true)',
            ],
            searchColumns: ['key', 'label', 'group'],
            listColumns: ['entity_type', 'scope', 'key', 'label', 'type', 'group', 'active'],
            tqlFields: fn () => CustomFieldDefinitionTqlFields::definitions(),
            storeRequest: StoreCustomFieldRequest::class,
            updateRequest: UpdateCustomFieldRequest::class,
            routeParameter: 'customFieldDefinition',
            displayColumn: 'label',
            rules: ['Cadastro, recorte e chave não mudam depois de criados; para isso, crie um campo novo.'],
            defaultSort: 'sort_order',
            description: 'Campos extras (personalizados) dos cadastros.',
        );
    }

    private static function pdvRegisters(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'pdv-registers',
            label: 'caixas PDV',
            entityLabel: 'caixa PDV',
            entityType: 'pdv_register',
            route: 'settings.pdv-registers.index',
            model: PdvRegister::class,
            permissions: [
                'view' => 'settings.pdv_registers.view',
                'create' => 'settings.pdv_registers.create',
                'update' => 'settings.pdv_registers.update',
                'delete' => 'settings.pdv_registers.delete',
            ],
            fields: [
                'name' => 'Nome do caixa, único por filial',
                'code' => 'Código curto',
                'branch_id' => 'Filial (obrigatória)',
                'financial_account_id' => 'Conta financeira do caixa (obrigatória)',
                'active' => 'Ativo (padrão true)',
            ],
            searchColumns: ['name', 'code'],
            listColumns: ['name', 'code', 'active'],
            tqlFields: fn () => PdvRegisterTqlFields::definitions(),
            storeRequest: StorePdvRegisterRequest::class,
            updateRequest: UpdatePdvRegisterRequest::class,
            routeParameter: 'pdvRegister',
            relations: [
                'branch_id' => ['model' => Branch::class, 'search' => ['name', 'trade_name'], 'label' => 'filial'],
                'financial_account_id' => ['model' => FinancialAccount::class, 'search' => ['name'], 'label' => 'conta financeira'],
            ],
            rules: ['Caixa com turno aberto não pode ser excluído.'],
            with: ['branch', 'financialAccount'],
            description: 'Caixas (terminais) do PDV por filial.',
            creator: function (array $data): Model {
                LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($data['branch_id'] ?? null);

                return PdvRegister::query()->create($data);
            },
            updater: function (Model $register, array $data): Model {
                $access = LocationAccess::resolveForAuthenticatedUser();
                $access->assertCanAccessBranch($register->getAttribute('branch_id'));
                $access->assertCanAccessBranch($data['branch_id'] ?? $register->getAttribute('branch_id'));
                $register->update($data);

                return $register;
            },
            beforeDelete: function (Model $register): ?string {
                LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($register->getAttribute('branch_id'));

                return $register->sessions()->where('status', 'open')->exists()
                    ? 'Não é possível excluir um caixa com turno aberto.'
                    : null;
            },
        );
    }
}
