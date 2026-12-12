<?php

namespace App\Support\Tql;

class FieldFormSubmissionTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'context' => ['column' => 'context', 'kind' => 'text'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'context' => 'Momento',
            'created_at' => 'Preenchido em',
        ];
    }
}
