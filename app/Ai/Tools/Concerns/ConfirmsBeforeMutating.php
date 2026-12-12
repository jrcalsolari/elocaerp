<?php

namespace App\Ai\Tools\Concerns;

use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Tools\Request;

/**
 * Toda tool que grava dados pede confirmação na interface antes de executar (RN-IA-02).
 *
 * Sem permissão, a tool roda direto para devolver o erro ao agente em vez de pedir uma confirmação
 * que falharia de qualquer forma.
 */
trait ConfirmsBeforeMutating
{
    use InteractsWithApprovals;

    abstract protected function mutationPermission(): string;

    protected function needsApproval(Request $request): Approval|bool
    {
        if ($this->checkPermission($this->mutationPermission()) !== null) {
            return false;
        }

        return Approval::required('Aguardando confirmação na interface.');
    }
}
