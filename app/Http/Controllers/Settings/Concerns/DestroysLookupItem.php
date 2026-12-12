<?php

namespace App\Http\Controllers\Settings\Concerns;

use App\Http\Requests\BulkDestroyRequest;
use App\Support\Http\BulkDestroysModels;
use App\Support\Http\HandlesModelDeletion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;

trait DestroysLookupItem
{
    use BulkDestroysModels;
    use HandlesModelDeletion;

    protected function destroyLookupItem(Model $model, string $modelClass, string $successMessage): RedirectResponse
    {
        return $this->deleteModel($model, $successMessage);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function bulkDestroyLookupItems(
        BulkDestroyRequest $request,
        string $modelClass,
        string $successMessage,
    ): RedirectResponse {
        return $this->bulkDeleteModels($request, $modelClass, $successMessage);
    }
}
