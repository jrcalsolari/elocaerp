<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model as EloquentModel;

/**
 * Cotação diária de câmbio (PTAX do Banco Central) usada para converter custos de IA para reais.
 */
class ExchangeRate extends EloquentModel
{
    use HasUuids;

    public const USD_BRL = 'USD_BRL';

    protected $fillable = [
        'currency_pair',
        'rate',
        'rate_date',
        'source',
    ];

    public function getConnectionName(): ?string
    {
        return 'central';
    }

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:6',
            'rate_date' => 'date',
        ];
    }
}
