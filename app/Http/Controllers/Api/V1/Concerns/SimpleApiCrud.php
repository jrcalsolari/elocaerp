<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Http\Resources\Api\V1\GenericModelResource;
use App\Support\Api\Concerns\ResolvesApiPagination;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

trait SimpleApiCrud
{
    use ResolvesApiPagination;

    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<string>  $searchColumns
     */
    protected function simpleIndex(
        Request $request,
        string $modelClass,
        ?string $permission = null,
        array $searchColumns = ['name'],
        ?callable $filter = null,
        array $with = [],
        string $orderColumn = 'name',
        string $orderDirection = 'asc',
    ): AnonymousResourceCollection {
        if ($permission !== null) {
            abort_unless($request->user()?->can($permission), 403);
        }

        $query = $modelClass::query();

        if ($with !== []) {
            $query->with($with);
        }

        if ($filter !== null) {
            $filter($query, $request);
        }

        $this->applySearchFilter($query, $request->string('q')->toString() ?: null, $searchColumns);

        return GenericModelResource::collection(
            $query->orderBy($orderColumn, $orderDirection)
                ->paginate($this->apiPerPage($request)),
        );
    }

    protected function simpleShow(
        Request $request,
        Model $model,
        ?string $permission = null,
    ): GenericModelResource {
        if ($permission !== null) {
            abort_unless($request->user()?->can($permission), 403);
        }

        return new GenericModelResource($model);
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $data
     */
    protected function simpleStore(
        Request $request,
        string $modelClass,
        array $data,
        ?string $permission = null,
    ): JsonResponse {
        if ($permission !== null) {
            abort_unless($request->user()?->can($permission), 403);
        }

        $model = $modelClass::query()->create($data);

        return (new GenericModelResource($model))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function simpleUpdate(
        Request $request,
        Model $model,
        array $data,
        ?string $permission = null,
    ): GenericModelResource {
        if ($permission !== null) {
            abort_unless($request->user()?->can($permission), 403);
        }

        $model->update($data);

        return new GenericModelResource($model->fresh());
    }

    protected function simpleDestroy(
        Request $request,
        Model $model,
        ?string $permission = null,
    ): JsonResponse {
        if ($permission !== null) {
            abort_unless($request->user()?->can($permission), 403);
        }

        $model->delete();

        return response()->json(null, 204);
    }
}
