<?php

namespace App\Support\Export;

use App\Models\Partner;
use App\Support\Tql\PartnerTqlFields;

final class PartnerListExportColumns
{
    /**
     * Mesma ordem/base das listagens de parceiros (RoleIndex + partnerPrimaryRelationColumns).
     *
     * @return array<int, array{key: string, label: string}>
     */
    public static function definitions(): array
    {
        $labels = PartnerTqlFields::labels();

        $keys = [
            'name',
            'document',
            'birth_date',
            'legal_name',
            'trade_name',
            'email',
            'phone',
            'whatsapp',
            'status',
            'created_at',
            'endereco_type',
            'endereco_zip_code',
            'endereco_street',
            'endereco_number',
            'endereco_complement',
            'endereco_neighborhood',
            'endereco_city',
            'endereco_state',
            'endereco_country',
            'contato_name',
            'contato_role',
            'contato_email',
            'contato_phone',
            'contato_whatsapp',
            'conta_corrente_bank_code',
            'conta_corrente_bank_name',
            'conta_corrente_agency',
            'conta_corrente_account_number',
            'conta_corrente_account_type',
            'conta_corrente_pix_key',
        ];

        $columns = [];

        foreach ($keys as $key) {
            $columns[] = [
                'key' => $key,
                'label' => $labels[$key] ?? $key,
            ];
        }

        return $columns;
    }

    /**
     * @param  list<string>  $selectedColumnKeys
     * @return array<string, string>
     */
    public static function mapRow(Partner $partner, array $selectedColumnKeys): array
    {
        $row = [];

        foreach ($selectedColumnKeys as $key) {
            $row[$key] = match (true) {
                $key === 'created_at' => $partner->created_at?->format('d/m/Y H:i') ?? '',
                $key === 'birth_date' => $partner->birth_date?->format('d/m/Y') ?? '',
                $key === 'status' => match ($partner->status) {
                    'active' => 'Ativo',
                    'inactive' => 'Inativo',
                    default => (string) ($partner->status ?? ''),
                },
                $key === 'type' => (string) ($partner->type?->value ?? $partner->type ?? ''),
                str_starts_with($key, 'endereco_') => self::relationField(
                    $partner->endereco,
                    substr($key, strlen('endereco_')),
                ),
                str_starts_with($key, 'contato_') => self::relationField(
                    $partner->contato,
                    substr($key, strlen('contato_')),
                ),
                str_starts_with($key, 'conta_corrente_') => self::relationField(
                    $partner->contaCorrente,
                    substr($key, strlen('conta_corrente_')),
                    [
                        'account_type' => [
                            'checking' => 'Corrente',
                            'savings' => 'Poupança',
                        ],
                    ],
                ),
                default => (string) ($partner->getAttribute($key) ?? ''),
            };
        }

        return $row;
    }

    /**
     * @param  array<string, string>|null  $enumLabels
     */
    private static function relationField(?object $relation, string $field, ?array $enumLabels = null): string
    {
        if ($relation === null) {
            return '';
        }

        $value = $relation->getAttribute($field);

        if ($enumLabels !== null && isset($enumLabels[(string) $value])) {
            return $enumLabels[(string) $value];
        }

        return (string) ($value ?? '');
    }
}
