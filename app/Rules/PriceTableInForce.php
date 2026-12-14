<?php

namespace App\Rules;

use App\Models\PriceTable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A tabela de preço escolhida no documento precisa estar ativa e vigente na data do documento
 * (`valid_from <= data <= valid_until`, limite nulo = sem limite). Documento já gravado com a mesma tabela
 * passa, para que editar um documento antigo não exija trocar a tabela que foi aplicada na época.
 */
class PriceTableInForce implements ValidationRule
{
    public function __construct(
        private readonly ?string $referenceDate = null,
        private readonly ?string $currentPriceTableId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if ($this->currentPriceTableId !== null && (string) $value === $this->currentPriceTableId) {
            return;
        }

        $table = PriceTable::query()->find($value);

        if ($table === null) {
            return;
        }

        if (! $table->active) {
            $fail("A tabela de preço \"{$table->name}\" está inativa.");

            return;
        }

        $status = $table->validityStatus($this->referenceDate);

        if ($status === PriceTable::VALIDITY_EXPIRED) {
            $fail("A tabela de preço \"{$table->name}\" venceu em {$table->valid_until->format('d/m/Y')}. Escolha uma tabela vigente.");
        } elseif ($status === PriceTable::VALIDITY_UPCOMING) {
            $fail("A tabela de preço \"{$table->name}\" só vale a partir de {$table->valid_from->format('d/m/Y')}. Escolha uma tabela vigente.");
        }
    }
}
