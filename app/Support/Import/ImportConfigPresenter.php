<?php

declare(strict_types=1);

namespace App\Support\Import;

use App\Models\User;
use App\Services\Import\ImportRunService;

/**
 * Configuração do botão "Importar" de uma listagem, ou null quando o cadastro não importa
 * ou o usuário não pode importar.
 */
final class ImportConfigPresenter
{
    /**
     * @return array{entity: string, label: string, singular: string}|null
     */
    public static function config(string $key): ?array
    {
        $registry = app(ImportableEntityRegistry::class);
        $user = auth()->user();

        if (! $registry->has($key) || ! $user instanceof User) {
            return null;
        }

        $entity = $registry->get($key);

        if (! app(ImportRunService::class)->canImport($user, $entity)) {
            return null;
        }

        return [
            'entity' => $entity->key(),
            'label' => $entity->label(),
            'singular' => $entity->singular(),
        ];
    }
}
