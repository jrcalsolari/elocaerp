<?php

namespace App\Support\Cache;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * Cache compartilhado por todos os tenants (catálogos fiscais, tabelas oficiais).
 *
 * O tenancy do stancl aplica tags em Cache::has/get/put. Usar store() dedicado
 * evita o wrapper e mantém a chave global.
 */
final class GlobalCache
{
    public static function repository(): Repository
    {
        return Cache::store('global');
    }
}
