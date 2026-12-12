<?php

namespace App\Http\Controllers\Partner;

use App\Enums\FormRequiredScope;
use App\Enums\PartnerRoleKind;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\InteractsWithPartnerPages;
use App\Http\Requests\BulkDestroyRequest;
use App\Models\Partner;
use App\Services\CustomField\CustomFieldService;
use App\Services\Partner\PartnerService;
use App\Services\Status\StatusService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\TqlListProps;
use App\Support\Tql\PartnerTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class BasePartnerRoleController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use InteractsWithPartnerPages;

    public function __construct()
    {
        $this->authorizeResource(Partner::class, 'partner');
    }

    abstract protected function roleKind(): PartnerRoleKind;

    public function index(
        Request $request,
        SimpleFieldQlService $tql,
        CustomFieldService $customFields,
        StatusService $statuses,
        PartnerService $service,
    ): Response {
        $role = $this->roleKind();
        $scope = FormRequiredScope::forPartnerRole($role);
        $fields = TqlRelationValues::enrichPartnerFields(
            $customFields->injectTqlFields('partner', PartnerTqlFields::definitions(), $scope),
        );

        $query = $service->queryForRole($role);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            $customFields->mergeTqlLabels('partner', PartnerTqlFields::labels(), $scope),
            ['name', 'email', 'document', 'phone', 'whatsapp'],
            ['document_digits', 'phone_digits', 'whatsapp_digits'],
        );

        return Inertia::render('Partners/RoleIndex', [
            'partnerRole' => $role->toFrontend(),
            'partners' => ListQuery::paginate(
                $query,
                $request,
                ['name', 'email', 'document', 'legal_name', 'phone', 'trade_name', 'status', 'created_at'],
                'name',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'partnerFormProps' => $this->partnerFormProps($customFields, $statuses, $role),
            'modalProps' => $this->resolveModalProps($request, $customFields, $statuses),
            'exportConfig' => CatalogListExportPresenter::config('partners.'.$role->value),
        ]);
    }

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
                $this->roleKind(),
            ),
            'show' => $this->partnerShowModalProps(
                $recordId ? (string) $recordId : null,
                $request,
                app(PartnerService::class),
                $this->roleKind(),
            ),
            default => null,
        };
    }

    protected function performStore(FormRequest $request, PartnerService $service): RedirectResponse
    {
        $partner = $service->create($request->validated());

        $message = $partner->wasRecentlyCreated
            ? "{$this->roleKind()->labelSingular()} criado com sucesso."
            : "Papel adicionado ao cadastro existente de {$partner->name}.";

        return $this->redirectAfterRoleSave($request, $partner, $message);
    }

    protected function performUpdate(FormRequest $request, Partner $partner, PartnerService $service): RedirectResponse
    {
        $this->ensurePartnerHasRole($partner);

        $service->update($partner, $request->validated());

        return $this->redirectAfterRoleSave(
            $request,
            $partner->fresh() ?? $partner,
            "{$this->roleKind()->labelSingular()} atualizado com sucesso.",
        );
    }

    public function destroy(Partner $partner): RedirectResponse
    {
        return $this->deleteModel(
            $partner,
            "{$this->roleKind()->labelSingular()} excluído com sucesso.",
            fn (Partner $model) => $this->ensurePartnerHasRole($model),
            successRedirect: redirect()->route($this->roleKind()->indexRoute()),
        );
    }

    public function bulkDestroy(BulkDestroyRequest $request, PartnerService $service): RedirectResponse
    {
        $role = $this->roleKind();

        $models = $service->queryForRole($role)
            ->whereIn('id', $request->validated('ids'))
            ->get();

        return $this->bulkDeleteCollection(
            $models,
            "{$role->labelPlural()} excluídos com sucesso.",
            fn (Partner $model) => $this->ensurePartnerHasRole($model),
        );
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'partners.'.$this->roleKind()->value);
    }

    protected function ensurePartnerHasRole(Partner $partner): void
    {
        abort_unless($partner->{$this->roleKind()->flagColumn()}, 404);
    }

    protected function roleIndexRedirect(Request $request): RedirectResponse
    {
        return redirect()->route($this->roleKind()->indexRoute());
    }

    protected function redirectAfterRoleSave(Request $request, Partner $partner, string $message): RedirectResponse
    {
        $entityKey = (string) $request->input('_relation_entity', 'partner');

        return $this->redirectWithRelationSaved(
            $request,
            $entityKey,
            $partner,
            $this->roleIndexRedirect($request)->with('success', $message),
            $message,
        );
    }
}
