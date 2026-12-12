<?php

namespace App\Support\Http;

use App\Http\Requests\BulkDestroyRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;

trait BulkDestroysModels
{
    use HandlesModelDeletion;

    /**
     * @param  class-string<Model>  $modelClass
     * @param  callable(BulkDestroyRequest, Model): void|null  $guard
     *
     * @deprecated Use bulkDeleteModels() via HandlesModelDeletion
     */
    protected function bulkDestroyModelsLegacy(
        BulkDestroyRequest $request,
        string $modelClass,
        ?callable $guard = null,
        ?string $successMessage = null,
    ): RedirectResponse {
        return $this->bulkDeleteModels(
            $request,
            $modelClass,
            $successMessage ?? 'Registros excluídos.',
            $guard ? fn (Model $model) => $guard($request, $model) : null,
        );
    }
}
