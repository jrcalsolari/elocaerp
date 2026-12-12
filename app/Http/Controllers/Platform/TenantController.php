<?php

namespace App\Http\Controllers\Platform;

use App\Enums\TenantPersonType;
use App\Enums\TenantProvisionStatus;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\StoreTenantRequest;
use App\Http\Requests\Platform\UpdateTenantRequest;
use App\Models\Domain;
use App\Models\Tenant;
use App\Services\Tenancy\TenantProvisioningService;
use App\Services\Tenancy\TenantProvisionProgressReporter;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\Tql\TenantTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantController extends Controller
{
    use ExportsCatalogList, ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = TenantTqlFields::definitions();
        $fields['person_type']['values'] = collect(TenantPersonType::cases())
            ->map(fn (TenantPersonType $type) => ['id' => $type->value, 'name' => $type->label()])
            ->values()
            ->all();
        $fields['provision_status']['values'] = collect(TenantProvisionStatus::cases())
            ->map(fn (TenantProvisionStatus $status) => ['id' => $status->value, 'name' => $status->label()])
            ->values()
            ->all();

        $query = Tenant::query()->with('domains');

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $digits = preg_replace('/\D/', '', $search) ?: '';
            $query->where(function ($builder) use ($search, $digits) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('trade_name', 'like', "%{$search}%")
                    ->orWhere('id', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('document', 'like', "%{$search}%");

                if ($digits !== '') {
                    $builder->orWhere('document_digits', 'like', "%{$digits}%");
                }
            });
        }

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            TenantTqlFields::labels(),
            [],
        );

        $tenants = ListQuery::paginate($query, $request, ['name', 'id', 'created_at'], 'name', 'asc');
        $tenants->through(fn (Tenant $tenant) => $this->serializeListTenant($tenant));

        $personTypeOptions = collect(TenantPersonType::cases())
            ->map(fn (TenantPersonType $type) => ['value' => $type->value, 'label' => $type->label()])
            ->values()
            ->all();

        return Inertia::render('Platform/Tenants/Index', [
            'tenants' => $tenants,
            'filters' => ListQuery::filters($request, [
                'search' => $search,
                'tql' => $tqlProps['filterValues']['tql'],
            ]),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'exportConfig' => CatalogListExportPresenter::config('platform-tenants'),
            'personTypeOptions' => $personTypeOptions,
            'modalProps' => $this->resolveListModalProps(
                $request,
                Tenant::class,
                fn () => ['record' => null, 'personTypeOptions' => $personTypeOptions],
                function (Tenant $tenant) use ($personTypeOptions) {
                    $tenant->load('domains');

                    return [
                        'record' => $this->serializeTenant($tenant),
                        'personTypeOptions' => $personTypeOptions,
                    ];
                },
            ),
        ]);
    }

    public function store(StoreTenantRequest $request, TenantProvisioningService $service): RedirectResponse
    {
        $tenant = $service->create($request->validated())->fresh();

        $message = $tenant->isProvisionReady()
            ? "Empresa {$tenant->name} criada com sucesso."
            : "Empresa {$tenant->name} está sendo criada. Acompanhe o progresso na listagem.";

        return back()->with('success', $message);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant, TenantProvisioningService $service): RedirectResponse
    {
        $tenant = $service->update($tenant, $request->validated());

        return back()->with('success', "Empresa {$tenant->name} atualizada com sucesso.");
    }

    public function destroy(Request $request, Tenant $tenant, TenantProvisioningService $service): RedirectResponse
    {
        try {
            $result = $service->delete($tenant);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        $message = "Empresa {$result['name']} removida. O cadastro e o banco de dados foram excluídos.";

        if ($result['was_current']) {
            return redirect()
                ->away($this->urlAfterDeletingCurrent($request))
                ->with('success', $message);
        }

        return redirect()->route('platform.tenants.index')->with('success', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeListTenant(Tenant $tenant): array
    {
        return [
            ...$this->serializeTenant($tenant),
            'person_type_label' => $tenant->person_type?->label() ?? '—',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTenant(Tenant $tenant): array
    {
        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'trade_name' => $tenant->trade_name,
            'person_type' => $tenant->person_type?->value,
            'person_type_label' => $tenant->person_type?->label() ?? '—',
            'document' => $tenant->document,
            'phone' => $tenant->phone,
            'email' => $tenant->email,
            'address' => $tenant->address ?? [],
            'domain' => $this->resolveDomainName($tenant),
            'provision_status' => $tenant->provision_status?->value ?? TenantProvisionStatus::Ready->value,
            'provision_status_label' => $tenant->provision_status?->label() ?? TenantProvisionStatus::Ready->label(),
            'provision_progress' => (int) ($tenant->provision_progress ?? 100),
            'provision_step' => $tenant->provision_step,
            'provision_step_label' => TenantProvisionProgressReporter::labelFor((string) ($tenant->provision_step ?? 'ready')),
            'provision_error' => $tenant->provision_error,
            'mfa_methods' => $tenant->security_mfa_methods ?? [],
            'field_max_technician_licenses' => $tenant->field_max_technician_licenses,
            'field_license_active_snapshot' => $tenant->field_license_active_snapshot,
            'field_license_snapshot_at' => $tenant->field_license_snapshot_at?->toIso8601String(),
            'created_at' => $tenant->created_at?->toIso8601String(),
        ];
    }

    private function resolveDomainName(Tenant $tenant): string
    {
        if ($tenant->relationLoaded('domains')) {
            $loaded = $tenant->domains->first()?->domain;
            if (is_string($loaded) && $loaded !== '') {
                return $loaded;
            }
        }

        $fromRelation = $tenant->domains()->value('domain');
        if (is_string($fromRelation) && $fromRelation !== '') {
            return $fromRelation;
        }

        $fromTable = Domain::query()->where('tenant_id', $tenant->id)->value('domain');
        if (is_string($fromTable) && $fromTable !== '') {
            return $fromTable;
        }

        return $tenant->id.'.'.config('tenancy.tenant_domain_suffix', 'localhost');
    }

    private function urlAfterDeletingCurrent(Request $request): string
    {
        $scheme = $request->getScheme() ?: 'http';
        $port = (int) $request->getPort();
        $suffix = in_array($port, [80, 443, 0], true) ? '' : ":{$port}";

        $remainingDomain = Domain::query()->orderBy('domain')->value('domain');

        if (is_string($remainingDomain) && $remainingDomain !== '') {
            return "{$scheme}://{$remainingDomain}{$suffix}/platform/tenants";
        }

        $central = collect(config('tenancy.central_domains', []))
            ->first(fn ($host) => $host === 'localhost')
            ?? (config('tenancy.central_domains')[0] ?? 'localhost');

        return "{$scheme}://{$central}{$suffix}/login";
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'platform-tenants');
    }
}
