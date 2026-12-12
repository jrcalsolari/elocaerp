<?php

namespace App\Construtor\Catalog\Contracts;

use App\Models\User;

interface AggregatableOperationHandler extends OperationHandler
{
    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $params
     */
    public function aggregate(User $user, array $filters, array $params, string $type, ?string $field): float|int;
}
