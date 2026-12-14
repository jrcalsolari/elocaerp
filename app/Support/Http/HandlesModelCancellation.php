<?php

namespace App\Support\Http;

use App\Exceptions\CancellationBlockedException;
use App\Http\Requests\BulkDestroyRequest;
use App\Services\Cancellation\EntityCancellationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

trait HandlesModelCancellation
{
    /**
     * @param  callable(Model): void|null  $beforeCancel
     */
    protected function cancelModel(
        Model $model,
        string $successMessage,
        ?callable $beforeCancel = null,
        string $errorBag = 'cancel',
        ?RedirectResponse $successRedirect = null,
        ?string $reason = null,
    ): RedirectResponse {
        try {
            app(EntityCancellationService::class)->cancel($model, $beforeCancel, $reason);

            return ($successRedirect ?? back())->with('success', $successMessage);
        } catch (CancellationBlockedException $e) {
            return back()->withErrors([$errorBag => $e->getMessage()]);
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  callable(Model): void|null  $beforeEach
     */
    protected function bulkCancelModels(
        BulkDestroyRequest $request,
        string $modelClass,
        string $successMessage,
        ?callable $beforeEach = null,
        string $errorBag = 'cancel',
        ?string $reason = null,
    ): RedirectResponse {
        $models = $modelClass::query()->whereIn('id', $request->validated('ids'))->get();

        return $this->bulkCancelCollection($models, $successMessage, $beforeEach, $errorBag, $reason);
    }

    /**
     * @param  iterable<int, Model>  $models
     * @param  callable(Model): void|null  $beforeEach
     */
    protected function bulkCancelCollection(
        iterable $models,
        string $successMessage,
        ?callable $beforeEach = null,
        string $errorBag = 'cancel',
        ?string $reason = null,
    ): RedirectResponse {
        try {
            app(EntityCancellationService::class)->bulkCancel($models, $beforeEach, $reason);

            return back()->with('success', $successMessage);
        } catch (CancellationBlockedException $e) {
            return back()->withErrors([$errorBag => $e->getMessage()]);
        }
    }

    /**
     * @param  callable(Model): void|null  $beforeCancel
     */
    protected function cancelModelJson(
        Model $model,
        ?callable $beforeCancel = null,
        ?string $reason = null,
    ): JsonResponse {
        try {
            app(EntityCancellationService::class)->cancel($model, $beforeCancel, $reason);

            return response()->json(null, 204);
        } catch (CancellationBlockedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
