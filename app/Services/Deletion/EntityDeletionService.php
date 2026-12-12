<?php

namespace App\Services\Deletion;

use App\Exceptions\DeletionBlockedException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EntityDeletionService
{
    /**
     * @param  callable(Model): void|null  $beforeDelete
     */
    public function delete(Model $model, ?callable $beforeDelete = null): void
    {
        DB::transaction(function () use ($model, $beforeDelete) {
            $beforeDelete?->__invoke($model);
            DeletionGuardRegistry::assertCanDelete($model);

            try {
                $model->delete();
            } catch (QueryException $e) {
                throw new DeletionBlockedException(
                    ['registros vinculados no banco de dados'],
                    $this->entityLabel($model),
                );
            }
        });
    }

    /**
     * @param  iterable<int, Model>  $models
     * @param  callable(Model): void|null  $beforeEach
     */
    public function bulkDelete(iterable $models, ?callable $beforeEach = null): void
    {
        $collection = $models instanceof Collection ? $models : collect($models);

        DB::transaction(function () use ($collection, $beforeEach) {
            foreach ($collection as $model) {
                $beforeEach?->__invoke($model);
                DeletionGuardRegistry::assertCanDelete($model);
            }

            foreach ($collection as $model) {
                try {
                    $model->delete();
                } catch (QueryException) {
                    throw new DeletionBlockedException(
                        ['registros vinculados no banco de dados'],
                        $this->entityLabel($model),
                    );
                }
            }
        });
    }

    private function entityLabel(Model $model): ?string
    {
        if (filled($model->name ?? null)) {
            return (string) $model->name;
        }

        if (filled($model->label ?? null)) {
            return (string) $model->label;
        }

        return null;
    }
}
