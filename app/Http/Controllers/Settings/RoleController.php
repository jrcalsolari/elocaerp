<?php

namespace App\Http\Controllers\Settings;

use App\Authorization\PermissionCatalog;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\Authorization\RoleManagementService;
use App\Support\Authorization\SystemRoles;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Onboarding\CompanyModulePermissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function __construct()
    {
        $this->authorizeResource(Role::class, 'role', [
            'except' => ['index'],
        ]);
    }

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Role::class);

        $roles = $this->visibleRolesQuery()
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => $role->displayLabel(),
                'is_system' => (bool) $role->is_system,
                'permissions_count' => SystemRoles::grantsFullAccess($role) ? null : $role->permissions->count(),
                'full_access' => SystemRoles::grantsFullAccess($role),
                'notifications_count' => $role->notificationSubscriptions->count(),
            ]);

        return Inertia::render('Settings/Roles/Index', [
            'roles' => $roles,
            'permissionModules' => CompanyModulePermissions::visiblePermissionModules(),
            'notificationEvents' => collect(CompanyModulePermissions::visibleNotificationEvents(PermissionCatalog::userFacingNotificationEvents()))
                ->map(fn (array $event, string $key) => [...$event, 'key' => $key])
                ->values()
                ->all(),
            'modalProps' => $this->resolveListModalProps(
                $request,
                Role::class,
                fn () => ['record' => null],
                function (Role $role) {
                    $this->ensureRoleInTenant($role);
                    $role->load(['permissions', 'notificationSubscriptions']);

                    return [
                        'record' => [
                            'id' => $role->id,
                            'name' => $role->name,
                            'label' => $role->displayLabel(),
                            'is_system' => (bool) $role->is_system,
                            'permissions' => $role->permissions->pluck('name')->values()->all(),
                            'notification_events' => $role->notificationSubscriptions->pluck('event_key')->values()->all(),
                            'locked' => SystemRoles::isImmutableSystemRole($role),
                            'full_access' => SystemRoles::grantsFullAccess($role),
                        ],
                    ];
                },
            ),
        ]);
    }

    public function store(Request $request, RoleManagementService $roles): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'label' => ['required', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
            'notification_events' => ['nullable', 'array'],
            'notification_events.*' => ['string'],
        ]);

        $roles->create($validated, $request->user());

        return back()->with('success', 'Perfil criado.');
    }

    public function update(Request $request, Role $role, RoleManagementService $roles): RedirectResponse
    {
        $this->ensureRoleInTenant($role);

        $validated = $request->validate([
            'label' => ['sometimes', 'required', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
            'notification_events' => ['nullable', 'array'],
            'notification_events.*' => ['string'],
        ]);

        $roles->update($role, $validated, $request->user());

        return back()->with('success', 'Perfil atualizado.');
    }

    public function destroy(Role $role, RoleManagementService $roles, Request $request): RedirectResponse
    {
        $this->ensureRoleInTenant($role);
        $roles->delete($role);

        return back()->with('success', 'Perfil excluído.');
    }

    private function visibleRolesQuery(): Builder
    {
        $query = Role::query()
            ->with(['permissions', 'notificationSubscriptions'])
            ->orderBy('label')
            ->orderBy('name');

        $query->whereNotIn('name', SystemRoles::hiddenFromProfileManagement());

        return $query;
    }

    private function ensureRoleInTenant(Role $role): void
    {
        abort_unless(tenancy()->initialized, 404);
        abort_unless(Role::query()->whereKey($role->id)->exists(), 404);

        if (in_array($role->name, SystemRoles::hiddenFromProfileManagement(), true)) {
            abort(404);
        }
    }
}
