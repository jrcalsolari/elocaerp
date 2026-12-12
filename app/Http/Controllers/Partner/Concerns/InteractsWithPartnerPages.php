<?php

namespace App\Http\Controllers\Partner\Concerns;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Enums\PartnerRoleKind;
use App\Http\Controllers\Concerns\InteractsWithRelatedRecordTabs;
use App\Models\Activity;
use App\Models\AddressType;
use App\Models\ContactType;
use App\Models\Partner;
use App\Models\PartnerClassification;
use App\Models\PartnerOrigin;
use App\Models\TenantMember;
use App\Models\User;
use App\Services\CustomField\CustomFieldService;
use App\Services\Form\FormFieldDefaultService;
use App\Services\Form\FormRequiredFieldService;
use App\Services\Partner\PartnerService;
use App\Services\Status\StatusService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Form\FormFieldDefaultCatalog;
use App\Support\Onboarding\CompanyModuleCatalog;
use App\Support\Onboarding\CompanyModules;
use App\Support\RelatedRecords\RelatedRecordTabRegistry;
use Illuminate\Http\Request;

trait InteractsWithPartnerPages
{
    use InteractsWithRelatedRecordTabs;

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveModalProps(Request $request, CustomFieldService $customFields, StatusService $statuses): ?array
    {
        $modal = $request->input('_modal');
        $recordId = $request->input('_record');

        return match ($modal) {
            'edit' => $this->partnerEditModalProps(
                $recordId ? (string) $recordId : null,
                $customFields,
                $statuses,
                $request,
                app(SimpleFieldQlService::class),
            ),
            'show' => $this->partnerShowModalProps(
                $recordId ? (string) $recordId : null,
                $request,
                app(PartnerService::class),
                null,
            ),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function partnerEditModalProps(
        ?string $partnerId,
        CustomFieldService $customFields,
        StatusService $statuses,
        ?Request $request = null,
        ?SimpleFieldQlService $tql = null,
        ?PartnerRoleKind $role = null,
    ): array {
        abort_unless($partnerId, 404);

        $partner = Partner::query()->findOrFail($partnerId);
        $partner->load(['contacts', 'addresses', 'roles', 'bankAccounts', 'partnerOrigin', 'partnerClassification', 'attachments', 'fieldTechnician']);

        $props = [
            'partner' => $partner,
            'attachments' => $partner->attachments,
            'initialTab' => $request?->query('tab'),
            ...$this->partnerFormProps($customFields, $statuses, $role),
        ];

        if ($request !== null && $tql !== null && $role !== null) {
            $props = array_merge(
                $props,
                $this->relatedRecordTabProps(
                    $request,
                    $tql,
                    RelatedRecordTabRegistry::partnerContext($role),
                    $partnerId,
                ),
            );
            $props['relatedModalProps'] = $this->relatedShowModalProps($request);
        }

        return $props;
    }

    /**
     * @return array<string, mixed>
     */
    protected function partnerShowModalProps(
        ?string $partnerId,
        Request $request,
        PartnerService $service,
        ?PartnerRoleKind $role = null,
    ): array {
        abort_unless($partnerId, 404);

        $partner = Partner::query()->findOrFail($partnerId);
        $this->loadPartnerFieldLocations($partner);
        $partner->load(['contacts', 'roles', 'bankAccounts', 'comments', 'partnerOrigin', 'partnerClassification']);

        $activities = Activity::query()
            ->where('subject_type', Partner::class)
            ->where('subject_id', $partner->id)
            ->latest()
            ->limit(20)
            ->get(['id', 'description', 'properties', 'created_at', 'causer_id']);

        $scope = FormRequiredScope::forPartnerRole($role);
        $formRequired = app(FormRequiredFieldService::class);

        return [
            'partner' => $partner,
            'duplicates' => $service->detectDuplicates($partner)->values(),
            'activities' => $activities,
            'focusDuplicates' => $request->boolean('focusDuplicates'),
            'requiredFieldMeta' => $formRequired->resolvedMeta(EntityType::Partner, $scope),
            'requiredFieldEntity' => 'partner',
            'canManageFieldLocations' => $request->user()?->can('update', $partner) ?? false,
        ];
    }

    protected function loadPartnerFieldLocations(Partner $partner): void
    {
        $partner->load([
            'addresses.locationSectors' => fn ($query) => $query->whereNull('archived_at')->orderBy('name'),
            'addresses.locationSectors.environments' => fn ($query) => $query->whereNull('archived_at')->orderBy('name'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function partnerFormProps(
        CustomFieldService $customFields,
        StatusService $statuses,
        ?PartnerRoleKind $role = null,
    ): array {
        $scope = FormRequiredScope::forPartnerRole($role);

        $formRequired = app(FormRequiredFieldService::class);
        $formDefaults = app(FormFieldDefaultService::class)->resolvedForPartnerCreate($scope);

        return [
            'statusDefinitions' => $statuses->getDefinitions(EntityType::Partner),
            'customFieldDefinitions' => $customFields->getDefinitions(EntityType::Partner, $role !== null ? $scope : null),
            'requiredFields' => $formRequired->resolvedKeys(EntityType::Partner, $scope),
            'requiredFieldMeta' => $formRequired->resolvedMeta(EntityType::Partner, $scope),
            'requiredFieldEntity' => 'partner',
            'formDefaults' => $formDefaults,
            'formDefaultFieldKeys' => collect(app(FormFieldDefaultCatalog::class)->fieldKeys(EntityType::Partner, $scope))
                ->reject(fn (string $key) => $key === 'type')
                ->values()
                ->all(),
            'brazilianStates' => collect(config('locerp.brazilian_states', []))->map(fn ($label, $code) => [
                'code' => $code,
                'label' => $label,
            ])->values(),
            'addressTypes' => AddressType::query()
                ->where('active', true)
                ->orderByDesc('is_primary')
                ->orderBy('name')
                ->get(['id', 'name', 'is_primary']),
            'contactTypes' => ContactType::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'partnerOrigins' => PartnerOrigin::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'partnerClassifications' => PartnerClassification::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'commercialResponsibles' => User::query()->orderBy('name')->get(['id', 'name']),
            'relatedTabs' => $role
                ? RelatedRecordTabRegistry::frontendTabsForPartnerRole($role)
                : [],
            ...$this->employeeFieldTechnicianFormProps($role),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function employeeFieldTechnicianFormProps(?PartnerRoleKind $role): array
    {
        if ($role !== PartnerRoleKind::Employee || ! CompanyModules::has(CompanyModuleCatalog::MODULE_FIELD)) {
            return [];
        }

        $user = request()->user();

        return [
            'fieldTechnicianFormProps' => [
                'canManage' => ($user?->can('field.technicians.create') || $user?->can('field.technicians.update')) ?? false,
                'tenantMemberOptions' => TenantMember::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->limit(200)
                    ->get(['id', 'name', 'email'])
                    ->map(fn (TenantMember $member) => [
                        'id' => $member->id,
                        'label' => trim($member->name.' · '.($member->email ?? '')),
                    ])
                    ->values()
                    ->all(),
            ],
        ];
    }
}
