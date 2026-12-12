<?php

namespace App\Http\Controllers\Settings\Concerns;

use Illuminate\Validation\Rule;

trait ValidatesUniqueLookupName
{
    /**
     * @return array<int, mixed>
     */
    protected function uniqueNameRules(string $table, mixed $ignoreId = null, bool $required = true): array
    {
        $unique = Rule::unique($table, 'name');

        if ($ignoreId !== null) {
            $unique->ignore($ignoreId);
        }

        $rules = [$required ? 'required' : 'sometimes', 'string', 'max:255', $unique];

        return $rules;
    }
}
