<?php

namespace App\Ai\Catalog\Entities;

use App\Ai\Capabilities\CapabilityScope;
use App\Enums\EntityType;
use App\Enums\TicketPriority;
use App\Http\Requests\Field\StoreFieldAbsenceRequest;
use App\Http\Requests\Field\StoreFieldActivityTypeRequest;
use App\Http\Requests\Field\StoreFieldFormTemplateRequest;
use App\Http\Requests\Field\StoreFieldRecurrenceRequest;
use App\Http\Requests\Field\StoreFieldSkillRequest;
use App\Http\Requests\Field\StoreFieldTeamRequest;
use App\Http\Requests\Field\StoreFieldTerritoryRequest;
use App\Http\Requests\Field\UpdateFieldActivityTypeRequest;
use App\Http\Requests\Field\UpdateFieldFormTemplateRequest;
use App\Http\Requests\Field\UpdateFieldRecurrenceRequest;
use App\Http\Requests\Field\UpdateFieldTeamRequest;
use App\Http\Requests\Settings\StoreSlaPolicyRequest;
use App\Http\Requests\Settings\UpdateSlaPolicyRequest;
use App\Models\FieldAbsence;
use App\Models\FieldActivityType;
use App\Models\FieldExpense;
use App\Models\FieldFormTemplate;
use App\Models\FieldPublicLink;
use App\Models\FieldRecurrence;
use App\Models\FieldSkill;
use App\Models\FieldTeam;
use App\Models\FieldTechnician;
use App\Models\FieldTerritory;
use App\Models\Partner;
use App\Models\SlaPolicy;
use App\Services\Field\FieldModuleRegistry;
use App\Support\Authorization\PermissionChecker;
use App\Support\Tql\FieldAbsenceTqlFields;
use App\Support\Tql\FieldActivityTypeTqlFields;
use App\Support\Tql\FieldExpenseTqlFields;
use App\Support\Tql\FieldFormTemplateTqlFields;
use App\Support\Tql\FieldPublicLinkTqlFields;
use App\Support\Tql\FieldRecurrenceTqlFields;
use App\Support\Tql\FieldSkillTqlFields;
use App\Support\Tql\FieldTeamTqlFields;
use App\Support\Tql\FieldTerritoryTqlFields;
use App\Support\Tql\SlaPolicyTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Cadastros de campo e de atendimento (SLA) atendidos pelo copiloto genérico. Itens arquivados ficam fora,
 * como na listagem; arquivar continua sendo uma ação da tela.
 */
final class FieldEntitySpecs
{
    /**
     * @return list<EntityAgentSpec>
     */
    public static function all(): array
    {
        return [
            self::activityTypes(),
            self::skills(),
            self::teams(),
            self::recurrences(),
            self::slaPolicies(),
            self::absences(),
            self::expenses(),
            self::formTemplates(),
            self::territories(),
            self::publicLinks(),
        ];
    }

    private static function activityTypes(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'field-activity-types',
            label: 'tipos de atividade de campo',
            entityLabel: 'tipo de atividade',
            entityType: 'field_activity_type',
            route: 'field.activity-types.index',
            model: FieldActivityType::class,
            permissions: [
                'view' => 'field.activity_types.view',
                'create' => 'field.activity_types.create',
                'update' => 'field.activity_types.update',
                'delete' => null,
            ],
            fields: [
                'name' => 'Nome do tipo de atividade (ex.: Instalação, Manutenção preventiva)',
                'color' => 'Cor hexadecimal #RRGGBB usada na agenda (ex.: #3B82F6)',
                'default_duration_minutes' => 'Duração padrão em minutos (15 a 1440)',
            ],
            searchColumns: ['name'],
            listColumns: ['name', 'color', 'default_duration_minutes'],
            tqlFields: fn () => FieldActivityTypeTqlFields::definitions(),
            storeRequest: StoreFieldActivityTypeRequest::class,
            updateRequest: UpdateFieldActivityTypeRequest::class,
            routeParameter: 'fieldActivityType',
            rules: [
                'Sem cor informada, sugira #3B82F6; sem duração, pergunte (padrão comum: 60 minutos).',
                'Não há exclusão: para tirar de uso, o usuário arquiva o tipo pela ação Arquivar da listagem.',
            ],
            scope: fn (Builder $query) => $query->whereNull('archived_at'),
            description: 'Tipos de atividade das visitas de campo: nome, cor na agenda e duração padrão.',
            listFilter: true,
        );
    }

    private static function skills(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'field-skills',
            label: 'habilidades de técnicos',
            entityLabel: 'habilidade',
            entityType: 'field_skill',
            route: 'field.skills.index',
            model: FieldSkill::class,
            permissions: [
                'view' => 'field.skills.view',
                'create' => 'field.skills.create',
                'update' => null,
                'delete' => null,
            ],
            fields: [
                'name' => 'Nome da habilidade (ex.: Elétrica, Refrigeração, NR-35)',
            ],
            searchColumns: ['name'],
            listColumns: ['name'],
            tqlFields: fn () => FieldSkillTqlFields::definitions(),
            storeRequest: StoreFieldSkillRequest::class,
            routeParameter: 'fieldSkill',
            rules: [
                'Antes de criar, consulte se já existe habilidade com nome igual ou parecido.',
                'Habilidades não são editadas nem excluídas: o usuário arquiva pela listagem.',
            ],
            scope: fn (Builder $query) => $query->whereNull('archived_at'),
            description: 'Habilidades usadas para qualificar técnicos de campo.',
            listFilter: true,
        );
    }

    private static function teams(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'field-teams',
            label: 'equipes de campo',
            entityLabel: 'equipe',
            entityType: 'field_team',
            route: 'field.teams.index',
            model: FieldTeam::class,
            permissions: [
                'view' => 'field.teams.view',
                'create' => 'field.teams.create',
                'update' => 'field.teams.update',
                'delete' => null,
            ],
            fields: [
                'name' => 'Nome da equipe (ex.: Equipe Norte)',
            ],
            searchColumns: ['name'],
            listColumns: ['name', 'technicians_count'],
            tqlFields: fn () => FieldTeamTqlFields::definitions(),
            storeRequest: StoreFieldTeamRequest::class,
            updateRequest: UpdateFieldTeamRequest::class,
            routeParameter: 'fieldTeam',
            rules: [
                'O assistente cria e renomeia equipes; os técnicos da equipe são escolhidos no formulário da tela.',
                'Não há exclusão: o usuário arquiva a equipe pela listagem.',
            ],
            scope: fn (Builder $query) => $query->whereNull('archived_at')->withCount('technicians'),
            description: 'Equipes de técnicos de campo: consulta, criação e renomeação.',
            listFilter: true,
            creator: fn (array $data): Model => FieldTeam::query()->create(['name' => $data['name']]),
            updater: function (Model $team, array $data): Model {
                $team->update(['name' => $data['name'] ?? $team->getAttribute('name')]);

                return $team;
            },
        );
    }

    private static function recurrences(): EntityAgentSpec
    {
        $assertPlansEnabled = function (): void {
            abort_unless(app(FieldModuleRegistry::class)->isEnabled('activity_plans'), 403, 'Planos de atividade não estão contratados para esta empresa.');
        };

        return new EntityAgentSpec(
            key: 'field-recurrences',
            label: 'recorrências de visitas',
            entityLabel: 'recorrência',
            entityType: 'field_recurrence',
            route: 'field.recurrences.index',
            model: FieldRecurrence::class,
            permissions: [
                'view' => 'field.recurrences.view',
                'create' => 'field.recurrences.create',
                'update' => 'field.recurrences.update',
                'delete' => null,
            ],
            fields: [
                'name' => 'Nome do plano recorrente (ex.: Preventiva mensal Cliente X)',
                'field_activity_type_id' => 'Tipo de atividade das visitas geradas',
                'partner_id' => 'Cliente atendido',
                'next_run_on' => 'Próxima geração (YYYY-MM-DD)',
            ],
            searchColumns: ['name'],
            listColumns: ['name', 'next_run_on'],
            tqlFields: fn () => FieldRecurrenceTqlFields::definitions(),
            storeRequest: StoreFieldRecurrenceRequest::class,
            updateRequest: UpdateFieldRecurrenceRequest::class,
            routeParameter: 'fieldRecurrence',
            relations: [
                'field_activity_type_id' => ['model' => FieldActivityType::class, 'search' => ['name'], 'label' => 'tipo de atividade'],
                'partner_id' => ['model' => Partner::class, 'search' => ['name', 'legal_name', 'document'], 'label' => 'cliente'],
            ],
            rules: [
                'A regra de repetição (frequência, dias) é configurada no formulário da tela; o assistente cuida de nome, cliente, tipo e próxima geração.',
                'Não há exclusão: o usuário arquiva a recorrência pela listagem.',
            ],
            scope: fn (Builder $query) => $query->whereNull('archived_at')->with(['partner:id,name', 'activityType:id,name']),
            description: 'Recorrências (planos de visitas periódicas) de campo: consulta, criação e ajuste.',
            listFilter: true,
            creator: function (array $data) use ($assertPlansEnabled): Model {
                $assertPlansEnabled();

                return FieldRecurrence::query()->create($data);
            },
            updater: function (Model $recurrence, array $data) use ($assertPlansEnabled): Model {
                $assertPlansEnabled();
                $recurrence->update($data);

                return $recurrence;
            },
            present: fn (Model $recurrence): array => ['activity_type' => $recurrence->activityType?->name],
        );
    }

    private static function slaPolicies(): EntityAgentSpec
    {
        $priorities = collect(TicketPriority::cases())
            ->map(fn (TicketPriority $priority) => "{$priority->value} ({$priority->label()})")
            ->join(', ');

        return new EntityAgentSpec(
            key: 'sla-policies',
            label: 'políticas de SLA',
            entityLabel: 'política de SLA',
            entityType: 'sla_policy',
            route: 'settings.sla-policies.index',
            model: SlaPolicy::class,
            permissions: [
                'view' => 'settings.sla_policies.view',
                'create' => 'settings.sla_policies.create',
                'update' => 'settings.sla_policies.update',
                'delete' => 'settings.sla_policies.delete',
            ],
            fields: [
                'name' => 'Nome da política (ex.: Contrato Ouro)',
                'is_default' => 'Política padrão dos chamados (só uma pode ser padrão)',
                'pause_on_waiting' => 'Pausa o prazo enquanto o chamado aguarda o cliente',
                'use_business_hours' => 'Conta o prazo só em horário comercial',
                'targets' => "Prazos por prioridade, objeto {prioridade: {first_response_minutes, resolution_minutes}} com todas as prioridades: {$priorities}",
                'field_targets' => 'Prazos de campo por prioridade (opcional), objeto {prioridade: {dispatch_minutes, on_site_minutes}}',
            ],
            searchColumns: ['name'],
            listColumns: ['name', 'is_default', 'pause_on_waiting', 'use_business_hours', 'targets'],
            tqlFields: fn () => SlaPolicyTqlFields::definitions(),
            storeRequest: StoreSlaPolicyRequest::class,
            updateRequest: UpdateSlaPolicyRequest::class,
            routeParameter: 'slaPolicy',
            rules: [
                'Prazos são em minutos (1 hora = 60, 1 dia corrido = 1440). A resolução nunca pode ser menor que a 1ª resposta.',
                'Ao criar, preencha targets para todas as prioridades; se o usuário não informar alguma, pergunte antes de propor.',
                'Marcar uma política como padrão desmarca a padrão anterior.',
                'A política padrão e políticas já usadas em chamados não podem ser excluídas.',
            ],
            description: 'Políticas de SLA dos chamados: prazos de 1ª resposta e resolução por prioridade.',
            listFilter: true,
            creator: function (array $data): Model {
                if ((bool) ($data['is_default'] ?? false)) {
                    SlaPolicy::query()->update(['is_default' => false]);
                }

                return SlaPolicy::query()->create($data);
            },
            updater: function (Model $policy, array $data): Model {
                if ((bool) ($data['is_default'] ?? false)) {
                    SlaPolicy::query()->whereKeyNot($policy->getKey())->update(['is_default' => false]);
                }

                $policy->update($data);

                return $policy;
            },
            beforeDelete: function (Model $policy): ?string {
                if ($policy->getAttribute('is_default')) {
                    return 'A política padrão não pode ser excluída.';
                }

                return $policy->ticketDetails()->exists() ? 'Política vinculada a chamados existentes.' : null;
            },
        );
    }

    /**
     * Técnicos ativos, achados pelo nome do parceiro vinculado.
     *
     * @return array{model: class-string<Model>, search: list<string>, label: string, display: string, scope: \Closure}
     */
    private static function technicianRelation(): array
    {
        return [
            'model' => FieldTechnician::class,
            'search' => ['partner.name'],
            'display' => 'partner.name',
            'label' => 'técnico',
            'scope' => fn (Builder $query) => $query->whereNull('archived_at'),
        ];
    }

    private static function absences(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'field-absences',
            label: 'ausências de técnicos',
            entityLabel: 'ausência',
            entityType: 'field_absence',
            route: 'field.absences.index',
            model: FieldAbsence::class,
            permissions: [
                'view' => 'field.technicians.view',
                'create' => 'field.technicians.create',
                'update' => null,
                'delete' => 'field.technicians.delete',
            ],
            fields: [
                'field_technician_id' => 'Técnico ausente',
                'starts_at' => 'Início da ausência (YYYY-MM-DD HH:MM)',
                'ends_at' => 'Fim da ausência (YYYY-MM-DD HH:MM), depois do início',
                'reason' => 'Motivo (ex.: Férias, Atestado, Treinamento)',
            ],
            searchColumns: ['reason'],
            listColumns: ['starts_at', 'ends_at', 'reason'],
            tqlFields: fn () => TqlRelationValues::enrichFieldAbsenceFields(FieldAbsenceTqlFields::definitions()),
            storeRequest: StoreFieldAbsenceRequest::class,
            routeParameter: 'fieldAbsence',
            displayColumn: 'reason',
            relations: ['field_technician_id' => self::technicianRelation()],
            rules: [
                'Ausência bloqueia a agenda do técnico no período: confirme técnico, início e fim antes de propor.',
                'Dia inteiro: use 00:00 no início e 23:59 no fim. Período de vários dias é uma única ausência.',
                'Antes de registrar, consulte se o técnico já tem ausência sobreposta no período.',
            ],
            defaultSort: 'starts_at',
            scope: fn (Builder $query) => $query->with('technician.partner:id,name')->orderByDesc('starts_at'),
            description: 'Ausências (férias, atestados, folgas) que bloqueiam a agenda dos técnicos de campo.',
            listFilter: true,
            creator: function (array $data): Model {
                abort_unless(PermissionChecker::userCan(auth()->user(), 'field.technicians.update'), 403, 'Sem permissão para alterar a agenda de técnicos.');

                return FieldAbsence::query()->create($data);
            },
            present: fn (Model $absence): array => ['technician' => $absence->technician?->partner?->name],
        );
    }

    private static function expenses(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'field-expenses',
            domain: CapabilityScope::DOMAIN_FIELD,
            label: 'despesas de campo',
            entityLabel: 'despesa',
            entityType: 'field_expense',
            route: 'field.expenses.index',
            model: FieldExpense::class,
            permissions: ['view' => 'field.expenses.view'],
            fields: [
                'amount' => 'Valor da despesa',
                'description' => 'Descrição',
                'status' => 'Situação (catálogo de Status de despesas de campo)',
            ],
            searchColumns: ['description'],
            listColumns: ['amount', 'description', 'status', 'expense_kind', 'created_at'],
            tqlFields: fn () => TqlRelationValues::enrichFieldExpenseFields(FieldExpenseTqlFields::definitions()),
            displayColumn: 'description',
            rules: [
                'Lançar ou alterar despesas: use as ações da tela (com confirmação). Rateio detalhado e anexos de comprovante ficam no formulário da tela.',
                'Valores totais vêm de totals/by_status calculados pelo servidor; para ranking por técnico, filtre por técnico e use os totals de cada consulta.',
            ],
            defaultSort: 'created_at',
            scope: fn (Builder $query) => $query->with(['technician.partner:id,name', 'allocations.serviceOrder:id,number'])->orderByDesc('created_at'),
            description: 'Despesas dos técnicos de campo com rateio por O.S.: valores, situação e técnico.',
            listFilter: true,
            statusEntity: EntityType::FieldExpense,
            present: fn (Model $expense): array => [
                'technician' => $expense->technician?->partner?->name,
                'service_orders' => $expense->allocations->map(fn ($allocation) => $allocation->serviceOrder?->number)->filter()->unique()->values()->all(),
            ],
            sumColumns: ['amount' => 'Valor'],
        );
    }

    private static function formTemplates(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'field-form-templates',
            label: 'formulários de campo',
            entityLabel: 'formulário',
            entityType: 'field_form_template',
            route: 'field.form-templates.index',
            model: FieldFormTemplate::class,
            permissions: [
                'view' => 'field.form_templates.view',
                'create' => 'field.form_templates.create',
                'update' => 'field.form_templates.update',
                'delete' => null,
            ],
            fields: [
                'name' => 'Nome do formulário (ex.: Checklist de instalação)',
                'schema' => 'Perguntas: lista de {key, label, type, required}; type = text|number|boolean|photo|signature; key em snake_case única no formulário',
            ],
            searchColumns: ['name'],
            listColumns: ['name', 'schema'],
            tqlFields: fn () => FieldFormTemplateTqlFields::definitions(),
            storeRequest: StoreFieldFormTemplateRequest::class,
            updateRequest: UpdateFieldFormTemplateRequest::class,
            routeParameter: 'fieldFormTemplate',
            rules: [
                'Monte perguntas objetivas que o técnico responde no celular; use photo para evidências e signature para aceite do cliente.',
                'Ao alterar, envie a lista schema COMPLETA (as perguntas mantidas mais as novas), nunca só a pergunta nova.',
                'Não há exclusão: o usuário arquiva o formulário pela listagem.',
            ],
            scope: fn (Builder $query) => $query->whereNull('archived_at'),
            description: 'Formulários (checklists) preenchidos pelos técnicos nas visitas: criação e ajuste das perguntas.',
            listFilter: true,
        );
    }

    private static function territories(): EntityAgentSpec
    {
        return new EntityAgentSpec(
            key: 'field-territories',
            label: 'territórios de atendimento',
            entityLabel: 'território',
            entityType: 'field_territory',
            route: 'field.territories.index',
            model: FieldTerritory::class,
            permissions: [
                'view' => 'field.technicians.view',
                'create' => 'field.technicians.create',
                'update' => null,
                'delete' => null,
            ],
            fields: [
                'name' => 'Nome do território (ex.: Zona Sul, Grande Campinas)',
            ],
            searchColumns: ['name'],
            listColumns: ['name'],
            tqlFields: fn () => FieldTerritoryTqlFields::definitions(),
            storeRequest: StoreFieldTerritoryRequest::class,
            routeParameter: 'fieldTerritory',
            rules: [
                'O assistente cria territórios pelo nome; o desenho do limite no mapa é feito na tela.',
                'Não há exclusão: o usuário arquiva o território pela listagem.',
            ],
            scope: fn (Builder $query) => $query->whereNull('archived_at'),
            description: 'Territórios (regiões) de atendimento de campo.',
            listFilter: true,
            creator: function (array $data): Model {
                abort_unless(app(FieldModuleRegistry::class)->isEnabled('territories'), 403, 'Territórios não estão contratados para esta empresa.');

                return FieldTerritory::query()->create($data);
            },
        );
    }

    private static function publicLinks(): EntityAgentSpec
    {
        $purposes = collect(TqlRelationValues::fieldPublicLinkPurposeValues())->pluck('name', 'id');

        return new EntityAgentSpec(
            key: 'field-public-links',
            label: 'links públicos de campo',
            entityLabel: 'link público',
            entityType: 'field_public_link',
            route: 'field.settings.public-links',
            model: FieldPublicLink::class,
            permissions: ['view' => 'field.settings.manage'],
            fields: [
                'purpose' => 'Finalidade: tracking (acompanhar O.S.), service_request (solicitar serviço), signature (assinatura), quotation (orçamento)',
                'expires_at' => 'Expira em (vazio = não expira)',
            ],
            searchColumns: ['token'],
            listColumns: ['purpose', 'expires_at', 'created_at'],
            tqlFields: fn () => TqlRelationValues::enrichFieldPublicLinkFields(FieldPublicLinkTqlFields::definitions()),
            displayColumn: 'purpose',
            rules: [
                'Links vencidos: expires_at no passado. Criar ou revogar links é feito na tela.',
                'O link dá acesso público: só cite a URL quando o usuário pedir.',
            ],
            defaultSort: 'created_at',
            scope: fn (Builder $query) => $query->orderByDesc('created_at'),
            description: 'Links públicos do portal de campo (acompanhamento de O.S., solicitação de serviço, assinatura e orçamento).',
            listFilter: true,
            present: fn (Model $link): array => [
                'purpose_label' => $purposes[$link->getAttribute('purpose')] ?? $link->getAttribute('purpose'),
                'url' => route('field.public.show', $link->getAttribute('token')),
            ],
        );
    }
}
