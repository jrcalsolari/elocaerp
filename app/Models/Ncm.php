<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ncm extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'description',
        'start_date',
        'end_date',
        'act_type',
        'act_number',
        'act_year',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'synced_at' => 'datetime',
        ];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Busca por descrição e código com ou sem máscara (3305.10.00 → 33051000).
     * Prefixo no código usa o índice único — adequado para catálogo ~10k.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $digits = preg_replace('/\D/', '', $term) ?? '';

        return $query->where(function (Builder $builder) use ($term, $digits) {
            $builder->where('description', 'like', '%'.$term.'%');

            if ($digits === '') {
                return;
            }

            if (strlen($digits) === 8) {
                $builder->orWhere('code', $digits);

                return;
            }

            $builder->orWhere('code', 'like', $digits.'%');
        });
    }

    public function getFormattedCodeAttribute(): string
    {
        $code = $this->code;

        if (strlen($code) !== 8) {
            return $code;
        }

        return substr($code, 0, 4).'.'.substr($code, 4, 2).'.'.substr($code, 6, 2);
    }

    public static function normalizeCode(string $code): ?string
    {
        $digits = preg_replace('/\D/', '', $code) ?? '';

        return strlen($digits) === 8 ? $digits : null;
    }

    public static function formatCode(string $code): string
    {
        if (strlen($code) !== 8) {
            return $code;
        }

        return substr($code, 0, 4).'.'.substr($code, 4, 2).'.'.substr($code, 6, 2);
    }

    public static function sanitizeDescription(string $description): string
    {
        $decoded = html_entity_decode($description, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = strip_tags($decoded);

        return trim(preg_replace('/\s+/u', ' ', $plain) ?? $plain);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function attributesFromApi(array $payload): array
    {
        $code = self::normalizeCode((string) ($payload['codigo'] ?? $payload['code'] ?? ''));

        if ($code === null) {
            return [];
        }

        return [
            'code' => $code,
            'description' => self::sanitizeDescription((string) ($payload['descricao'] ?? $payload['description'] ?? '')),
            'start_date' => $payload['data_inicio'] ?? $payload['start_date'] ?? null,
            'end_date' => $payload['data_fim'] ?? $payload['end_date'] ?? null,
            'act_type' => $payload['tipo_ato'] ?? $payload['act_type'] ?? null,
            'act_number' => $payload['numero_ato'] ?? $payload['act_number'] ?? null,
            'act_year' => isset($payload['ano_ato']) ? (string) $payload['ano_ato'] : ($payload['act_year'] ?? null),
            'synced_at' => now()->toDateTimeString(),
        ];
    }
}
