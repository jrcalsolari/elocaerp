<?php

namespace App\Models;

use App\Enums\AiUsageOperation;
use Database\Factories\AiModelPricingFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as EloquentModel;

/**
 * Tabela de preços versionada por provedor/modelo/operação. Mudança de preço = nova linha com nova vigência.
 */
class AiModelPricing extends EloquentModel
{
    /** @use HasFactory<AiModelPricingFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'provider',
        'model',
        'operation',
        'min_context_tokens',
        'input_per_mtok_usd',
        'cached_input_per_mtok_usd',
        'cache_write_per_mtok_usd',
        'output_per_mtok_usd',
        'per_unit_usd',
        'unit_type',
        'effective_from',
        'effective_to',
        'source_url',
        'notes',
    ];

    public function getConnectionName(): ?string
    {
        return 'central';
    }

    protected function casts(): array
    {
        return [
            'operation' => AiUsageOperation::class,
            'min_context_tokens' => 'integer',
            'input_per_mtok_usd' => 'decimal:6',
            'cached_input_per_mtok_usd' => 'decimal:6',
            'cache_write_per_mtok_usd' => 'decimal:6',
            'output_per_mtok_usd' => 'decimal:6',
            'per_unit_usd' => 'decimal:8',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function matchesModel(string $model): bool
    {
        if (str_ends_with($this->model, '*')) {
            return str_starts_with($model, rtrim($this->model, '*'));
        }

        return $this->model === $model;
    }
}
