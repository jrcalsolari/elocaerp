<?php

namespace App\Services\Integrations\Inbound\Targets;

use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\Role\StoreEmployeePartnerRequest;
use App\Http\Requests\Partner\Role\UpdateEmployeePartnerRequest;
use App\Models\Partner;
use App\Services\Field\FieldTechnicianPartnerSyncService;
use App\Services\Partner\PartnerService;
use Illuminate\Database\Eloquent\Model;

/**
 * Funcionário: além do cadastro do parceiro, liga ou desliga o técnico de campo (licença e mochila)
 * pelo mesmo serviço da tela de Funcionários, respeitando as permissões de técnico.
 */
class EmployeePartnerTarget extends PartnerRoleTarget
{
    public function __construct()
    {
        parent::__construct(PartnerRoleKind::Employee);
    }

    /**
     * Mesmas regras da tela de Funcionários, que incluem o técnico de campo.
     */
    public function storeRequest(): string
    {
        return StoreEmployeePartnerRequest::class;
    }

    public function updateRequest(): string
    {
        return UpdateEmployeePartnerRequest::class;
    }

    public function create(array $data): Model
    {
        [$partnerData, $technician] = $this->splitTechnician($data);
        $partner = app(PartnerService::class)->create($partnerData);
        $this->syncTechnician($partner, $technician, 'field.technicians.create');

        return $partner;
    }

    public function update(Model $record, array $data): Model
    {
        /** @var Partner $record */
        [$partnerData, $technician] = $this->splitTechnician($data);
        $partner = app(PartnerService::class)->update($record, $partnerData)->fresh() ?? $record;
        $this->syncTechnician($partner, $technician, 'field.technicians.update');

        return $partner;
    }

    /**
     * Sem a coluna "técnico de campo", trazer dados do técnico (ex.: licença) já indica que ele é técnico.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: array{is_field_technician: bool, field_technician: array<string, mixed>}|null}
     */
    private function splitTechnician(array $data): array
    {
        $flag = $data['is_field_technician'] ?? null;
        $profile = array_filter(
            is_array($data['field_technician'] ?? null) ? $data['field_technician'] : [],
            fn ($value) => $value !== null,
        );
        unset($data['is_field_technician'], $data['field_technician']);

        if ($flag === null && $profile === []) {
            return [$data, null];
        }

        return [$data, [
            'is_field_technician' => $flag === null ? true : (bool) $flag,
            'field_technician' => $profile,
        ]];
    }

    /**
     * @param  array{is_field_technician: bool, field_technician: array<string, mixed>}|null  $technician
     */
    private function syncTechnician(Partner $partner, ?array $technician, string $permission): void
    {
        if ($technician === null || ! auth()->user()?->can($permission)) {
            return;
        }

        app(FieldTechnicianPartnerSyncService::class)->sync(
            $partner->fresh() ?? $partner,
            $technician['is_field_technician'],
            $technician['field_technician'],
        );
    }
}
