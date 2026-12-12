<?php

namespace App\Construtor\Schema;

use App\Models\ConstrutorSchemaTable;
use Illuminate\Database\Eloquent\Model as EloquentModel;

class ExtTableModelFactory
{
    public function make(ConstrutorSchemaTable $registry): EloquentModel
    {
        return DynamicExtModel::forTable($registry->table_name);
    }

    public function resolve(string $slug): ?EloquentModel
    {
        $registry = ConstrutorSchemaTable::query()->where('slug', $slug)->first();

        if ($registry === null) {
            return null;
        }

        return $this->make($registry);
    }
}
