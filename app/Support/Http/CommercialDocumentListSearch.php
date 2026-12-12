<?php

namespace App\Support\Http;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class CommercialDocumentListSearch
{
    public static function apply(Builder $query, Request $request): void
    {
        $search = trim((string) $request->input('search', ''));

        if ($search === '') {
            return;
        }

        $like = '%'.$search.'%';

        $query->where(function (Builder $q) use ($like) {
            $q->where('number', 'like', $like)
                ->orWhereHas(
                    'parties.partner',
                    fn (Builder $partner) => $partner->where('name', 'like', $like),
                );
        });
    }
}
