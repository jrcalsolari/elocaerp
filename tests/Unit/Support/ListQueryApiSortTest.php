<?php

use App\Models\Partner;
use App\Support\Http\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

it('applies ascending and descending sort from request query', function () {
    withTenant(function () {
        $run = Str::lower(Str::random(8));
        $zeta = "Zeta Sort {$run}";
        $alpha = "Alpha Sort {$run}";

        $created = collect([$zeta, $alpha])->map(fn (string $name) => Partner::query()->create([
            'type' => 'pf',
            'name' => $name,
            'is_client' => true,
        ]));

        $base = Partner::query()
            ->where('is_client', true)
            ->whereIn('name', [$zeta, $alpha]);

        $ascRequest = Request::create('/test', 'GET', ['sort' => 'name', 'direction' => 'asc']);
        $ascQuery = clone $base;
        ListQuery::applySort($ascQuery, $ascRequest, ['name', 'email', 'created_at'], 'name', 'asc');

        expect($ascQuery->pluck('name')->all())->toBe([$alpha, $zeta]);

        $descRequest = Request::create('/test', 'GET', ['sort' => 'name', 'direction' => 'desc']);
        $descQuery = clone $base;
        ListQuery::applySort($descQuery, $descRequest, ['name', 'email', 'created_at'], 'name', 'asc');

        expect($descQuery->pluck('name')->all())->toBe([$zeta, $alpha]);

        $created->each(fn (Partner $partner) => $partner->forceDelete());
    });
});
