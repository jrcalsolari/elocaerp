<?php

declare(strict_types=1);

namespace App\Construtor\Runtime;

use Illuminate\Support\Facades\Cache;

/**
 * Erros que o preview do navegador reporta (runtime React, falhas de API, compilação), por página.
 */
final class PreviewErrorStore
{
    private const LIMIT = 15;

    /**
     * @param  array{message: string, kind?: string|null, detail?: string|null}  $error
     */
    public static function push(string $pageId, array $error): void
    {
        $errors = self::recent($pageId);
        $entry = [
            'kind' => mb_substr((string) ($error['kind'] ?? 'runtime'), 0, 20),
            'message' => mb_substr((string) $error['message'], 0, 1000),
            'detail' => mb_substr((string) ($error['detail'] ?? ''), 0, 3000),
            'at' => now()->toIso8601String(),
        ];

        $errors = array_values(array_filter($errors, fn (array $item) => $item['message'] !== $entry['message']));
        array_unshift($errors, $entry);

        Cache::put(self::key($pageId), array_slice($errors, 0, self::LIMIT), now()->addDay());
    }

    /**
     * @return list<array{kind: string, message: string, detail: string, at: string}>
     */
    public static function recent(string $pageId): array
    {
        $errors = Cache::get(self::key($pageId), []);

        return is_array($errors) ? $errors : [];
    }

    public static function clear(string $pageId): void
    {
        Cache::forget(self::key($pageId));
    }

    private static function key(string $pageId): string
    {
        return 'construtor:preview-errors:'.(tenant('id') ?? 'central').':'.$pageId;
    }
}
