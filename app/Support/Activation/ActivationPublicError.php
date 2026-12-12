<?php

declare(strict_types=1);

namespace App\Support\Activation;

use Illuminate\Support\Str;
use Throwable;

class ActivationPublicError
{
    public static function message(Throwable $exception): string
    {
        $message = $exception->getMessage();

        foreach ([' (Connection:', ' (SQL:'] as $marker) {
            $cut = strpos($message, $marker);

            if ($cut !== false) {
                $message = substr($message, 0, $cut);
                break;
            }
        }

        $message = trim((string) preg_replace('/\s+/', ' ', $message));

        if ($message === '') {
            return 'Falha ao gravar a importação.';
        }

        return Str::limit($message, 500);
    }
}
