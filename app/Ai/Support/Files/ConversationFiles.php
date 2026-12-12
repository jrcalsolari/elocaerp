<?php

namespace App\Ai\Support\Files;

use App\Models\AiConversation;
use App\Support\Storage\TemporaryObjectTransfer;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Arquivos enviados pelo usuário numa conversa com a GIA.
 *
 * O arquivo já está no bucket temporário (upload pré-assinado direto do navegador); a conversa
 * guarda só a chave, validada para o tenant atual, em context.files com um id curto (arquivo_1…).
 */
class ConversationFiles
{
    public const MAX_FILES_PER_TURN = 5;

    public function __construct(
        private readonly TemporaryObjectTransfer $transfer,
    ) {}

    /**
     * @param  list<array{key: string, name: string, mime?: string|null, size?: int|null}>  $uploads
     * @return list<array{id: string, key: string, name: string, mime: string, size: int}>
     */
    public function attach(AiConversation $conversation, array $uploads): array
    {
        if (count($uploads) > self::MAX_FILES_PER_TURN) {
            throw new InvalidArgumentException('Envie no máximo '.self::MAX_FILES_PER_TURN.' arquivos por vez.');
        }

        $context = is_array($conversation->context) ? $conversation->context : [];
        $files = is_array($context['files'] ?? null) ? $context['files'] : [];
        $disk = Storage::disk($this->transfer->diskName());
        $added = [];

        foreach ($uploads as $upload) {
            $key = (string) ($upload['key'] ?? '');
            $this->transfer->assertIncomingKey($key);

            if (! $disk->exists($key)) {
                throw new InvalidArgumentException('O arquivo enviado não foi encontrado. Envie de novo.');
            }

            $file = [
                'id' => 'arquivo_'.(count($files) + 1),
                'key' => $key,
                'name' => basename(str_replace('\\', '/', (string) ($upload['name'] ?? 'arquivo'))),
                'mime' => (string) ($upload['mime'] ?? 'application/octet-stream'),
                'size' => (int) $disk->size($key),
            ];

            $files[] = $file;
            $added[] = $file;
        }

        $conversation->update(['context' => [...$context, 'files' => $files]]);

        return $added;
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array{id: string, key: string, name: string, mime: string, size: int}|null
     */
    public static function find(?array $context, string $fileId): ?array
    {
        $files = is_array($context['files'] ?? null) ? $context['files'] : [];

        foreach (array_reverse($files) as $file) {
            if (($file['id'] ?? null) === $fileId || ($file['name'] ?? null) === $fileId) {
                return $file;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return list<array{id: string, name: string}>
     */
    public static function summary(?array $context): array
    {
        $files = is_array($context['files'] ?? null) ? $context['files'] : [];

        return array_map(fn (array $file) => ['id' => (string) $file['id'], 'name' => (string) $file['name']], $files);
    }
}
