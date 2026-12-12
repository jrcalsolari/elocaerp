<?php

declare(strict_types=1);

namespace App\Enums;

enum ActivationProposalReviewState: string
{
    case Draft = 'draft';
    case Ready = 'ready';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Aguardando análise fiscal',
            self::Ready => 'Pronta para revisão',
        };
    }
}
