<?php

declare(strict_types=1);

namespace App\Enums;

enum ActivationProposalDecision: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Committed = 'committed';
    case CommitFailed = 'commit_failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Accepted => 'Aceita',
            self::Rejected => 'Rejeitada',
            self::Committed => 'Gravada',
            self::CommitFailed => 'Falha ao gravar',
        };
    }
}
