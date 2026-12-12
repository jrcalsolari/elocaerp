<?php

namespace App\Support\Field;

final class FieldPauseReasonCatalog
{
    /**
     * @return list<array{code: string, label: string}>
     */
    public static function all(): array
    {
        return [
            ['code' => 'lunch', 'label' => 'Almoço / intervalo'],
            ['code' => 'waiting_parts', 'label' => 'Aguardando peça ou material'],
            ['code' => 'waiting_client', 'label' => 'Aguardando cliente'],
            ['code' => 'technical', 'label' => 'Dificuldade técnica'],
            ['code' => 'traffic', 'label' => 'Trânsito / deslocamento'],
            ['code' => 'other', 'label' => 'Outro'],
        ];
    }
}
