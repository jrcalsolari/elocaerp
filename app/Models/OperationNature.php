<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationNature extends Model
{
    protected $fillable = [
        'name',
        'pattern',
        'direction',
        'nfe_purpose',
        'final_consumer',
        'service_type',
        'tax_group_id',
        'cfop_internal',
        'cfop_interstate',
        'complementary_info',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'final_consumer' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function taxGroup(): BelongsTo
    {
        return $this->belongsTo(TaxGroup::class);
    }

    /**
     * @var array<string, string>
     */
    public const PATTERN_LABELS = [
        'sale' => 'Venda',
        'purchase' => 'Compra',
        'rental' => 'Locação',
        'rental_return' => 'Retorno de locação',
        'service' => 'Prestação de serviços',
    ];

    /**
     * @var array<string, string>
     */
    public const DIRECTION_LABELS = [
        'outbound' => 'Saída',
        'inbound' => 'Entrada',
    ];

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.$term.'%';
        $normalized = mb_strtolower($term);
        $matched = [];

        foreach ([...self::PATTERN_LABELS, ...self::DIRECTION_LABELS] as $value => $label) {
            if (str_contains(mb_strtolower($label), $normalized) || str_contains($normalized, mb_strtolower($label))) {
                $matched[] = $value;
            }
        }

        return $query->where(function (Builder $builder) use ($like, $matched) {
            $builder->where('name', 'like', $like)
                ->orWhere('pattern', 'like', $like)
                ->orWhere('direction', 'like', $like)
                ->orWhere('cfop_internal', 'like', $like)
                ->orWhere('cfop_interstate', 'like', $like)
                ->orWhereHas('taxGroup', fn (Builder $taxGroup) => $taxGroup->where('name', 'like', $like));

            if ($matched !== []) {
                $builder->orWhereIn('pattern', $matched)
                    ->orWhereIn('direction', $matched);
            }
        });
    }
}
