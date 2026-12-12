<?php

namespace App\Casts;

use App\Models\SlaPolicy;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

class SlaPolicyTargetsCast implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, array{first_response_minutes: int, resolution_minutes: int}>
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        $decoded = is_array($value) ? $value : json_decode(is_string($value) ? $value : '[]', true);

        return SlaPolicy::normalizeTargets($decoded);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        return json_encode(SlaPolicy::normalizeTargets($value), JSON_UNESCAPED_UNICODE);
    }
}
