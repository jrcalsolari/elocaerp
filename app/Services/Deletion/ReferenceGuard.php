<?php

namespace App\Services\Deletion;

use Illuminate\Database\Eloquent\Model;

final class ReferenceGuard
{
    /**
     * @param  class-string<Model>  $modelClass
     */
    public static function blocking(string $modelClass, string $column, mixed $value, string $label): ?string
    {
        if ($value === null) {
            return null;
        }

        return $modelClass::query()->where($column, $value)->exists() ? $label : null;
    }

    public static function blockingWhere(string $modelClass, string $label, callable $constraint): ?string
    {
        $query = $modelClass::query();
        $constraint($query);

        return $query->exists() ? $label : null;
    }
}
