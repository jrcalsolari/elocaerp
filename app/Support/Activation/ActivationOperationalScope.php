<?php

declare(strict_types=1);

namespace App\Support\Activation;

use App\Enums\RecordOrigin;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use Illuminate\Database\Eloquent\Builder;

final class ActivationOperationalScope
{
    /**
     * @return Builder<FiscalDocument>
     */
    public static function fiscalDocuments(): Builder
    {
        return self::excludeActivationImport(FiscalDocument::query());
    }

    /**
     * @return Builder<CommercialDocument>
     */
    public static function commercialDocuments(): Builder
    {
        return CommercialDocument::query()->where(function (Builder $inner) {
            $inner->whereNull('metadata->activation_import')
                ->orWhere('metadata->activation_import', '!=', true);
        });
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function excludeActivationImport(Builder $query): Builder
    {
        return $query->where(function (Builder $inner) {
            $inner->whereNull('record_origin')
                ->orWhere('record_origin', '!=', RecordOrigin::ActivationImport->value);
        });
    }
}
