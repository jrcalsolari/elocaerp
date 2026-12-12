<?php

namespace App\Construtor\Catalog\Contracts;

use App\Models\User;

interface OperationHandler
{
    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function execute(User $user, array $filters = [], array $params = [], int $page = 1, int $perPage = 15): array;
}
