<?php

namespace App\Http\Controllers\Partner;

use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\Role\StoreEmployeePartnerRequest;
use App\Http\Requests\Partner\Role\UpdateEmployeePartnerRequest;
use App\Models\Partner;
use App\Services\Field\FieldTechnicianPartnerSyncService;
use App\Services\Partner\PartnerService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class EmployeePartnerController extends BasePartnerRoleController
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Employee;
    }

    public function store(StoreEmployeePartnerRequest $request, PartnerService $service): RedirectResponse
    {
        return $this->performStore($request, $service);
    }

    public function update(UpdateEmployeePartnerRequest $request, Partner $partner, PartnerService $service): RedirectResponse
    {
        return $this->performUpdate($request, $partner, $service);
    }

    protected function performStore(FormRequest $request, PartnerService $service): RedirectResponse
    {
        $validated = $request->validated();
        [$partnerPayload, $fieldTechnicianPayload] = $this->splitFieldTechnicianPayload($validated);

        $partner = DB::transaction(function () use ($service, $request, $partnerPayload, $fieldTechnicianPayload) {
            $partner = $service->create($partnerPayload);
            $this->syncFieldTechnicianFromRequest($request, $partner, $fieldTechnicianPayload, creating: true);

            return $partner;
        });

        $message = $partner->wasRecentlyCreated
            ? "{$this->roleKind()->labelSingular()} criado com sucesso."
            : "Papel adicionado ao cadastro existente de {$partner->name}.";

        return $this->redirectAfterRoleSave($request, $partner, $message);
    }

    protected function performUpdate(FormRequest $request, Partner $partner, PartnerService $service): RedirectResponse
    {
        $this->ensurePartnerHasRole($partner);

        $validated = $request->validated();
        [$partnerPayload, $fieldTechnicianPayload] = $this->splitFieldTechnicianPayload($validated);

        DB::transaction(function () use ($service, $request, $partner, $partnerPayload, $fieldTechnicianPayload) {
            $service->update($partner, $partnerPayload);
            $this->syncFieldTechnicianFromRequest($request, $partner->fresh(), $fieldTechnicianPayload, creating: false);
        });

        return $this->redirectAfterRoleSave(
            $request,
            $partner->fresh() ?? $partner,
            "{$this->roleKind()->labelSingular()} atualizado com sucesso.",
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{0: array<string, mixed>, 1: array{is_field_technician: bool, field_technician: array<string, mixed>}}
     */
    private function splitFieldTechnicianPayload(array $validated): array
    {
        $isFieldTechnician = (bool) ($validated['is_field_technician'] ?? false);
        $profile = is_array($validated['field_technician'] ?? null) ? $validated['field_technician'] : [];

        unset($validated['is_field_technician'], $validated['field_technician']);

        return [
            $validated,
            [
                'is_field_technician' => $isFieldTechnician,
                'field_technician' => $profile,
            ],
        ];
    }

    /**
     * @param  array{is_field_technician: bool, field_technician: array<string, mixed>}  $fieldTechnicianPayload
     */
    private function syncFieldTechnicianFromRequest(
        FormRequest $request,
        Partner $partner,
        array $fieldTechnicianPayload,
        bool $creating,
    ): void {
        $permission = $creating ? 'field.technicians.create' : 'field.technicians.update';

        if (! $request->user()?->can($permission)) {
            return;
        }

        app(FieldTechnicianPartnerSyncService::class)->sync(
            $partner,
            $fieldTechnicianPayload['is_field_technician'],
            $fieldTechnicianPayload['field_technician'],
        );
    }
}
