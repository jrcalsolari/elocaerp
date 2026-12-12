<?php

declare(strict_types=1);

namespace App\Support\Import\Readers;

use Generator;

/**
 * Leitura em streaming de um arquivo tabular: cada linha sai como lista de células em texto.
 */
interface TabularReader
{
    /**
     * @return list<string>
     */
    public function sheets(): array;

    /**
     * Linhas da aba (a primeira aba quando nula), indexadas pelo número da linha no arquivo (base 1).
     *
     * @return Generator<int, list<string>>
     */
    public function rows(?string $sheet = null): Generator;
}
