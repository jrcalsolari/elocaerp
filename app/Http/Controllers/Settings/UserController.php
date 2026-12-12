<?php

namespace App\Http\Controllers\Settings;

use App\Exceptions\DeletionBlockedException;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Models\Branch;
use App\Models\Role;
use App\Models\TenantMember;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Auth\TemporaryPasswordService;
use App\Services\Organization\UserLocationAccessService;
use App\Services\Tenancy\TenantMemberSyncService;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Auth\RoleAssignmentGuard;
use App\Support\Auth\TenantUserVisibility;
use App\Support\Authorization\SystemRoles;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\UserTqlFields;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    use ExportsCatalogList, FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function __construct()
    {
        $this->authorizeResource(User::class, 'user', [
            'except' => ['index'],
        ]);
    }

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $this->authorize('viewAny', User::class);

        $fields = UserTqlFields::definitions();
        $tenantId = tenant('id');
        $currentUser = $request->user();
        $roles = $this->assignableRolesFor($currentUser);

        $query = User::query()
            ->where(function ($builder) use ($tenantId, $currentUser) {
                $builder->whereHas('tenants', fn ($q) => $q->where('tenants.id', $tenantId));

                if ($currentUser?->isMaster()) {
                    $builder->orWhere('is_master', true);
                }
            });
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql, ['name', 'email']);

        $users = ListQuery::paginate($query, $request, ['name', 'email', 'created_at'], 'name', 'asc');
        $this->attachTenantRolesToUsers($users);

        $organizationTree = $this->organizationTreeForForm();

        return Inertia::render('Settings/Users/Index', [
            'users' => $users,
            'filters' => ListQuery::filters($request, $filterValues),
            'roles' => $roles,
            'organizationTree' => $organizationTree,
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'exportConfig' => CatalogListExportPresenter::config('settings-users'),
            'fieldLabels' => UserTqlFields::labels(),
            'modalProps' => $this->resolveListModalProps(
                $request,
                User::class,
                fn () => [
                    'record' => null,
                    'roles' => $roles,
                    'organizationTree' => $organizationTree,
                ],
                function (User $user) use ($currentUser, $roles, $organizationTree) {
                    $this->ensureUserVisibleInCurrentTenant($user);
                    $roles = $this->assignableRolesFor($currentUser, $user);
                    $member = TenantMember::query()->find($user->id);
                    $location = $member
                        ? app(UserLocationAccessService::class)->payloadForMember($member, $user)
                        : ['location_access' => 'all', 'branch_ids' => [], 'warehouse_ids' => []];

                    return [
                        'record' => [
                            'id' => $user->id,
                            'name' => $user->name,
                            'email' => $user->email,
                            'role' => $user->tenantMember()?->roles->first()?->name ?? '',
                            'is_master' => $user->isMaster(),
                            ...$location,
                        ],
                        'roles' => $roles,
                        'organizationTree' => $organizationTree,
                    ];
                },
            ),
        ]);
    }

    public function store(
        Request $request,
        TenantMemberSyncService $memberSync,
        TemporaryPasswordService $temporaryPasswords,
        UserLocationAccessService $locationAccess,
    ): RedirectResponse {
        $validated = $this->validateUserPayload($request, creating: true);

        RoleAssignmentGuard::assertCanAssign($request->user(), $validated['role'] ?? null);

        $tenant = tenant();
        $email = strtolower($validated['email']);
        $isNewUser = false;

        $user = User::query()->where('email', $email)->first();

        if ($user) {
            if ($user->isMaster()) {
                return back()->withErrors(['email' => 'Usuários master não podem ser vinculados como usuários do tenant.']);
            }

            if ($user->tenants()->where('tenants.id', $tenant->getKey())->exists()) {
                return back()->withErrors(['email' => 'Este usuário já pertence a esta empresa.']);
            }

            $user->tenants()->attach($tenant->getKey());
        } else {
            $isNewUser = true;
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $email,
                'password' => Str::password(32),
            ]);

            $user->tenants()->attach($tenant->getKey());
            $temporaryPasswords->issueAndNotify($user);
        }

        $member = $memberSync->upsertForTenant($tenant->getKey(), $user);

        if (! empty($validated['role'])) {
            $user->syncRoles([$validated['role']]);
        }

        if (! $user->isMaster()) {
            $locationAccess->syncForMember($member, $user, $validated, $validated['role'] ?? SystemRoles::OPERATOR, $request->user());
        }

        $message = $isNewUser
            ? 'Usuário criado. A senha provisória foi enviada por e-mail.'
            : 'Usuário vinculado à empresa.';

        return $this->backWithRelationSaved($request, 'commercialResponsible', $user, $message);
    }

    public function update(
        Request $request,
        User $user,
        UserLocationAccessService $locationAccess,
    ): RedirectResponse {
        TenantUserVisibility::assertMutable($request->user(), $user);

        $validated = $this->validateUserPayload($request, creating: false, user: $user);

        RoleAssignmentGuard::assertCanAssign($request->user(), $validated['role'] ?? null, $user);

        $user->update(collect($validated)->only(['name', 'email'])->all());

        if (array_key_exists('role', $validated)) {
            $user->syncRoles($validated['role'] ? [$validated['role']] : []);
        }

        $member = TenantMember::query()->find($user->id);

        if ($member && ! $user->isMaster()) {
            $locationAccess->syncForMember($member, $user, $validated, $validated['role'] ?? SystemRoles::OPERATOR, $request->user());
        }

        return $this->backWithRelationSaved($request, 'commercialResponsible', $user->fresh(), 'Usuário atualizado.');
    }

    public function resendTemporaryPassword(User $user, TemporaryPasswordService $temporaryPasswords): RedirectResponse
    {
        $this->authorize('update', $user);
        $this->ensureUserVisibleInCurrentTenant($user);

        if ($user->isMaster()) {
            return back()->withErrors(['user' => 'Usuários master não recebem senha provisória por esta tela.']);
        }

        $temporaryPasswords->issueAndNotify($user);

        return back()->with('success', 'Senha provisória reenviada por e-mail.');
    }

    public function destroy(Request $request, User $user, TenantMemberSyncService $memberSync): RedirectResponse
    {
        $this->ensureUserInCurrentTenant($user);

        if ($user->id === $request->user()?->id) {
            return back()->withErrors(['user' => 'Você não pode remover seu próprio usuário desta empresa.']);
        }

        $tenantId = tenant()->getKey();
        tenant()->users()->detach($user->id);
        $memberSync->deactivateForTenant($tenantId, $user->id);

        return back()->with('success', 'Usuário desvinculado desta empresa.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        $this->authorize('delete', User::class);

        $tenant = tenant();
        $ids = collect($request->validated('ids'))
            ->reject(fn ($id) => (string) $id === (string) $request->user()?->id);

        if ($ids->isEmpty()) {
            return back()->withErrors(['user' => 'Nenhum usuário válido para remoção.']);
        }

        $users = User::query()
            ->whereIn('id', $ids)
            ->where('is_master', false)
            ->whereHas('tenants', fn ($q) => $q->where('tenants.id', $tenant->getKey()))
            ->get();

        $tenant->users()->detach($users->pluck('id'));

        return back()->with('success', 'Usuários desvinculados desta empresa.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateUserPayload(Request $request, bool $creating, ?User $user = null): array
    {
        $role = $request->input('role');
        $requiresLocation = ! $user?->isMaster()
            && $role !== SystemRoles::SUPER
            && ($role !== SystemRoles::ADMIN || $request->boolean('location_restricted'));

        $rules = [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'email' => [
                $creating ? 'required' : 'sometimes',
                'email',
                'max:255',
                Rule::unique(User::class, 'email')->ignore($user?->id),
            ],
            'role' => ['nullable', 'string', 'exists:roles,name'],
            'location_access' => ['nullable', 'string', 'in:all,restricted'],
            'location_restricted' => ['sometimes', 'boolean'],
            'branch_ids' => [Rule::requiredIf($requiresLocation && $request->input('location_access', 'restricted') === 'restricted'), 'array'],
            'branch_ids.*' => ['uuid'],
            'warehouse_ids' => [Rule::requiredIf($requiresLocation && $request->input('location_access', 'restricted') === 'restricted'), 'array'],
            'warehouse_ids.*' => ['uuid'],
        ];

        $validated = $request->validate($rules);

        if (($validated['role'] ?? null) === SystemRoles::ADMIN && ! ($validated['location_restricted'] ?? false)) {
            $validated['location_access'] = 'all';
        }

        if ($user?->isMaster() || ($validated['role'] ?? null) === SystemRoles::SUPER) {
            $validated['location_access'] = 'all';
        }

        return $validated;
    }

    /**
     * @return list<array{id: string, name: string, is_main: bool, warehouses: list<array{id: string, name: string, branch_id: string}>}>
     */
    private function organizationTreeForForm(): array
    {
        $branches = Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'is_main']);
        $warehouses = Warehouse::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'branch_id']);
        $warehousesByBranch = $warehouses->groupBy('branch_id');

        return $branches->map(function (Branch $branch) use ($warehousesByBranch) {
            $items = ($warehousesByBranch->get($branch->id) ?? collect())
                ->map(fn (Warehouse $w) => [
                    'id' => (string) $w->id,
                    'name' => $w->name,
                    'branch_id' => (string) $w->branch_id,
                ])
                ->values()
                ->all();

            return [
                'id' => (string) $branch->id,
                'name' => $branch->name,
                'is_main' => (bool) $branch->is_main,
                'warehouses' => $items,
            ];
        })->values()->all();
    }

    private function ensureUserVisibleInCurrentTenant(User $user): void
    {
        TenantUserVisibility::assertVisible($user);
    }

    private function ensureUserInCurrentTenant(User $user): void
    {
        if ($user->isMaster()) {
            throw new DeletionBlockedException(['usuários master não são gerenciados nesta tela']);
        }

        if (! $user->canAccessTenant(tenant())) {
            abort(404);
        }
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'settings-users');
    }

    /**
     * @return list<array{name: string, label: string}>
     */
    private function assignableRolesFor(?User $actor, ?User $target = null): array
    {
        $query = Role::query()->orderBy('label')->orderBy('name');

        $includeSuper = $target?->isMaster() === true;

        if (! $includeSuper) {
            $query->where('name', '!=', SystemRoles::SUPER);
        }

        return $query
            ->get(['name', 'label'])
            ->map(fn (Role $role) => [
                'name' => $role->name,
                'label' => $role->displayLabel(),
            ])
            ->values()
            ->all();
    }

    private function attachTenantRolesToUsers(LengthAwarePaginator $users): void
    {
        $ids = collect($users->items())->pluck('id')->all();

        if ($ids === []) {
            return;
        }

        $members = TenantMember::query()
            ->whereIn('id', $ids)
            ->with('roles')
            ->get()
            ->keyBy('id');

        foreach ($users as $user) {
            $role = $members->get($user->id)?->roles->first();

            $user->setAttribute('role', $role?->name ?? '');
            $user->setAttribute('role_label', $role?->displayLabel() ?? '');
        }
    }
}
