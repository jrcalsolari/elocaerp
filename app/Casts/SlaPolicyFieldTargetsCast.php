<?php

namespace App\Casts;

use App\Models\SlaPolicy;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

class SlaPolicyFieldTargetsCast implements CastsAttributes
{
    /**
     * @return array<string, array{dispatch_minutes: int, on_site_minutes: int}>
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        $decoded = is_array($value) ? $value : json_decode(is_string($value) ? $value : '[]', true);

        return SlaPolicy::normalizeFieldTargets($decoded);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return json_encode(SlaPolicy::normalizeFieldTargets($value), JSON_UNESCAPED_UNICODE);
    }
}
