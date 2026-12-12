<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Inertia\Support\Header;

trait HandlesInertiaPartialReload
{
    /**
     * @return list<string>|null null = página completa
     */
    protected function inertiaPartialProps(Request $request): ?array
    {
        $only = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) $request->header(Header::PARTIAL_ONLY)),
        )));

        if ($only === []) {
            return null;
        }

        return $only;
    }

    /**
     * @param  list<string>|null  $partialOnly
     * @param  list<string>  $keys
     */
    protected function inertiaNeedsProps(?array $partialOnly, array $keys): bool
    {
        if ($partialOnly === null || $partialOnly === []) {
            return true;
        }

        return count(array_intersect($partialOnly, $keys)) > 0;
    }
}
