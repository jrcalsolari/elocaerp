<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\User;
use App\Support\Api\Concerns\ResolvesApiPagination;
use App\Support\Auth\TenantUserVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserApiController extends Controller
{
    use ResolvesApiPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('settings.users.manage'), 403);

        $query = User::query()
            ->whereHas('tenants', fn ($q) => $q->where('tenants.id', tenant('id')))
            ->orderBy('name');

        $this->applySearchFilter($query, $request->string('q')->toString() ?: null, ['name', 'email']);

        return GenericModelResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(Request $request, User $user): GenericModelResource
    {
        abort_unless($request->user()?->can('settings.users.manage'), 403);
        TenantUserVisibility::assertVisible($user);

        return new GenericModelResource($user);
    }

    public function update(Request $request, User $user): GenericModelResource
    {
        abort_unless($request->user()?->can('settings.users.manage'), 403);
        TenantUserVisibility::assertMutable($request->user(), $user);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'max:255'],
        ]);

        $user->update($data);

        return new GenericModelResource($user->fresh());
    }
}
