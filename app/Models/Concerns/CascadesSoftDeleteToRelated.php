<?php

namespace App\Models\Concerns;

trait CascadesSoftDeleteToRelated
{
    public static function bootCascadesSoftDeleteToRelated(): void
    {
        static::deleting(function ($model) {
            if (method_exists($model, 'isForceDeleting') && $model->isForceDeleting()) {
                return;
            }

            foreach ($model->cascadeSoftDeleteRelations() as $relation) {
                $model->{$relation}()->each(function ($related) {
                    if (method_exists($related, 'trashed') && $related->trashed()) {
                        return;
                    }

                    $related->delete();
                });
            }
        });
    }

    /**
     * @return list<string>
     */
    protected function cascadeSoftDeleteRelations(): array
    {
        return [];
    }
}
