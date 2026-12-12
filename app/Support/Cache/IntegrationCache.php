<?php

namespace App\Support\Cache;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * Cache global para consultas externas (CEP, CNPJ).
 *
 * O tenancy do stancl aplica tags em Cache::has/get/put, mas drivers como
 * database e file não suportam tagging. Usar store() contorna o wrapper.
 */
final class IntegrationCache
{
    public static function repository(): Repository
    {
        return Cache::store('integrations');
    }
}
