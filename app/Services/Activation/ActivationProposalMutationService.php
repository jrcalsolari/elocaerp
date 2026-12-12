<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProposal;
use InvalidArgumentException;

final class ActivationProposalMutationService
{
    public function updatePayload(ActivationProposal $proposal, array $patch): ActivationProposal
    {
        if ($proposal->status !== ActivationProposalStatus::Pending) {
            throw new InvalidArgumentException('Só é possível editar propostas pendentes.');
        }

        $allowed = match ($proposal->kind) {
            ActivationProposalKind::Partner => ['name', 'document', 'trade_name', 'email', 'state_registration'],
            ActivationProposalKind::Product => ['name', 'unit', 'gtin', 'ncm', 'supplier_code'],
            default => ['name'],
        };

        $payload = $proposal->payload;

        foreach ($patch as $key => $value) {
            if (! in_array($key, $allowed, true)) {
                continue;
            }

            $payload[$key] = $value;
        }

        $proposal->update(['payload' => $payload]);

        return $proposal->fresh();
    }
}
