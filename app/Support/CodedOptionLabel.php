<?php

namespace App\Support;

final class CodedOptionLabel
{
    public static function format(?string $code, ?string $description): string
    {
        $code = trim((string) $code);
        $description = trim((string) $description);

        if ($code !== '' && $description !== '') {
            return "{$code} - {$description}";
        }

        return $description !== '' ? $description : $code;
    }
}
