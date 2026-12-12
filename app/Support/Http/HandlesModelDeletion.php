<?php

namespace App\Support\Http;

use App\Exceptions\DeletionBlockedException;
use App\Http\Requests\BulkDestroyRequest;
use App\Services\Deletion\EntityDeletionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

trait HandlesModelDeletion
{
    /**
     * @param  callable(Model): void|null  $beforeDelete
     */
    protected function deleteModel(
        Model $model,
        string $successMessage,
        ?callable $beforeDelete = null,
        string $errorBag = 'delete',
        ?RedirectResponse $successRedirect = null,
    ): RedirectResponse {
        try {
            app(EntityDeletionService::class)->delete($model, $beforeDelete);

            return ($successRedirect ?? back())->with('success', $successMessage);
        } catch (DeletionBlockedException $e) {
            return back()->withErrors([$errorBag => $e->getMessage()]);
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  callable(Model): void|null  $beforeEach
     */
    protected function bulkDeleteModels(
        BulkDestroyRequest $request,
        string $modelClass,
        string $successMessage,
        ?callable $beforeEach = null,
        string $errorBag = 'delete',
    ): RedirectResponse {
        $models = $modelClass::query()->whereIn('id', $request->validated('ids'))->get();

        return $this->bulkDeleteCollection($models, $successMessage, $beforeEach, $errorBag);
    }

    /**
     * @param  iterable<int, Model>  $models
     * @param  callable(Model): void|null  $beforeEach
     */
    protected function bulkDeleteCollection(
        iterable $models,
        string $successMessage,
        ?callable $beforeEach = null,
        string $errorBag = 'delete',
    ): RedirectResponse {
        try {
            app(EntityDeletionService::class)->bulkDelete($models, $beforeEach);

            return back()->with('success', $successMessage);
        } catch (DeletionBlockedException $e) {
            return back()->withErrors([$errorBag => $e->getMessage()]);
        }
    }

    /**
     * @param  callable(Model): void|null  $beforeDelete
     */
    protected function deleteModelJson(
        Model $model,
        ?callable $beforeDelete = null,
    ): JsonResponse {
        try {
            app(EntityDeletionService::class)->delete($model, $beforeDelete);

            return response()->json(null, 204);
        } catch (DeletionBlockedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
