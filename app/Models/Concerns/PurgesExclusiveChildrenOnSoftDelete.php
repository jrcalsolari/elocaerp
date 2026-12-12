<?php

namespace App\Models\Concerns;

trait PurgesExclusiveChildrenOnSoftDelete
{
    public static function bootPurgesExclusiveChildrenOnSoftDelete(): void
    {
        static::deleting(function ($model) {
            if (method_exists($model, 'isForceDeleting') && $model->isForceDeleting()) {
                return;
            }

            foreach ($model->exclusiveChildRelations() as $relation) {
                $model->{$relation}()->delete();
            }
        });
    }

    /**
     * @return list<string>
     */
    protected function exclusiveChildRelations(): array
    {
        return [];
    }
}
