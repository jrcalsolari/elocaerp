<?php

namespace App\Services\Integrations\Inbound\Targets;

use App\Enums\EntityType;
use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\StorePartnerRequest;
use App\Http\Requests\Partner\UpdatePartnerRequest;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Database\Eloquent\Model;

/**
 * Cliente, lead, fornecedor, transportadora, representante ou funcionário: um destino por papel,
 * gravado na tabela unificada de cadastros com a flag do papel ligada.
 */
class PartnerRoleTarget extends AbstractInboundTarget
{
    public function __construct(
        private readonly PartnerRoleKind $role,
    ) {}

    public function key(): string
    {
        return $this->role->serviceRoleKey();
    }

    public function label(): string
    {
        return $this->role->labelSingular();
    }

    public function icon(): string
    {
        return $this->role->icon();
    }

    public function group(): string
    {
        return 'Cadastros';
    }

    public function description(): string
    {
        return match ($this->role) {
            PartnerRoleKind::Lead => 'Contatos vindos de formulários, landing pages e CRMs.',
            PartnerRoleKind::Client => 'Clientes vindos de lojas virtuais, CRMs e marketplaces.',
            PartnerRoleKind::Supplier => 'Fornecedores sincronizados de outros sistemas.',
            PartnerRoleKind::Carrier => 'Transportadoras de plataformas de frete.',
            PartnerRoleKind::Representative => 'Representantes e vendedores externos.',
            PartnerRoleKind::Employee => 'Funcionários vindos do RH ou da folha.',
        };
    }

    public function modelClass(): string
    {
        return Partner::class;
    }

    public function table(): string
    {
        return 'partners';
    }

    public function children(): array
    {
        return [
            'contacts' => ['label' => 'Contatos', 'table' => 'partner_contacts'],
            'addresses' => ['label' => 'Endereços', 'table' => 'partner_addresses'],
            'bank_accounts' => ['label' => 'Contas bancárias', 'table' => 'partner_bank_accounts'],
        ];
    }

    public function essentialFields(): array
    {
        return ['name', 'document', 'email', 'phone', 'whatsapp', 'trade_name'];
    }

    public function hiddenFields(): array
    {
        return [
            ...parent::hiddenFields(),
            'roles',
            'is_lead',
            'is_client',
            'is_supplier',
            'is_carrier',
            'is_representative',
            'is_employee',
        ];
    }

    public function inferredFields(): array
    {
        return ['type'];
    }

    public function forcedValues(): array
    {
        return [
            $this->role->flagColumn() => true,
            'roles' => [$this->role->serviceRoleKey()],
        ];
    }

    public function storeRequest(): string
    {
        return StorePartnerRequest::class;
    }

    public function updateRequest(): string
    {
        return UpdatePartnerRequest::class;
    }

    public function updateRouteParameter(): ?string
    {
        return 'partner';
    }

    /**
     * Sem tipo mapeado, infere pelo documento: 11 dígitos = pessoa física, 14 = jurídica.
     */
    public function preparePayload(array $payload, ?Model $existing): array
    {
        if (blank($payload['type'] ?? null)) {
            $digits = BrazilianInputNormalizer::digitsOnly($payload['document'] ?? null) ?? '';
            $payload['type'] = match (strlen($digits)) {
                11 => 'pf',
                14 => 'pj',
                default => $existing?->getAttribute('type')?->value ?? $existing?->getAttribute('type') ?? 'simplified',
            };
        }

        return $payload;
    }

    public function create(array $data): Model
    {
        return app(PartnerService::class)->create($data);
    }

    public function update(Model $record, array $data): Model
    {
        /** @var Partner $record */
        return app(PartnerService::class)->update($record, $data)->fresh() ?? $record;
    }

    protected function statusEntityType(): ?EntityType
    {
        return EntityType::Partner;
    }

    public function indexRoute(): ?string
    {
        return 'partners.'.$this->role->value.'.index';
    }

    public function permission(): string
    {
        return $this->role->permissionPrefix().'.create';
    }
}
