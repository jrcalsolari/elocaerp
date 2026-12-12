<?php

declare(strict_types=1);

namespace App\Support\Activation;

use App\Models\ActivationFile;
use Closure;

/**
 * Pagina activation_files por id sem incluir JSON na operação de ordenação do MySQL.
 */
final class ActivationFileChunkWalker
{
    /**
     * @param  list<string>  $stateValues
     * @param  list<string>  $columns  Colunas a hidratar após o chunk (além de id)
     * @param  Closure(ActivationFile): void  $callback
     */
    public static function forProject(
        string $projectId,
        array $stateValues,
        int $chunkSize,
        array $columns,
        Closure $callback,
    ): void {
        $hydrate = array_values(array_unique(array_merge(['id'], $columns)));

        ActivationFile::query()
            ->where('activation_project_id', $projectId)
            ->whereIn('state', $stateValues)
            ->select(['id'])
            ->orderBy('id')
            ->chunkById($chunkSize, function ($rows) use ($hydrate, $callback) {
                ActivationFile::query()
                    ->whereIn('id', $rows->pluck('id'))
                    ->orderBy('id')
                    ->get($hydrate)
                    ->each($callback);
            });
    }
}
