<?php

namespace App\Support\Commercial;

use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\SalesChannel;

final class CommercialDocumentListPresenter
{
    /**
     * Garante vendedor e canal no payload da listagem (snake_case),
     * sem inventar dados quando a relação não existe.
     *
     * @return array<string, mixed>
     */
    public static function forList(CommercialDocument $document): array
    {
        $document->loadMissing(['parties.partner', 'salesChannel']);

        $row = $document->toArray();
        $salesperson = $document->parties->firstWhere('role', 'salesperson')?->partner;
        $channel = $document->salesChannel;

        $row['salesperson'] = self::namedRef($salesperson);
        $row['sales_channel'] = self::namedRef($channel);

        $row['parties'] = $document->parties
            ->map(static function ($party) {
                return [
                    'id' => $party->id,
                    'role' => $party->role,
                    'partner_id' => $party->partner_id,
                    'partner' => self::namedRef($party->partner),
                ];
            })
            ->values()
            ->all();

        return $row;
    }

    /**
     * @return array{id: string, name: string}|null
     */
    private static function namedRef(Partner|SalesChannel|null $model): ?array
    {
        if ($model === null || ! filled($model->name)) {
            return null;
        }

        return [
            'id' => $model->id,
            'name' => $model->name,
        ];
    }
}
