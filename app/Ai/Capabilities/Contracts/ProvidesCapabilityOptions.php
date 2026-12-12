<?php

namespace App\Ai\Capabilities\Contracts;

use App\Ai\Capabilities\CapabilityScope;
use App\Models\User;

/**
 * Capacidade com escolhas determinísticas antes de rodar (simulações aplicáveis, sugestões de investigação…).
 */
interface ProvidesCapabilityOptions
{
    /**
     * @return array<string, mixed>
     */
    public function options(User $user, CapabilityScope $scope): array;
}
