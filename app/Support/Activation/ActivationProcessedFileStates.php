<?php

declare(strict_types=1);

namespace App\Support\Activation;

use App\Enums\ActivationFileState;

final class ActivationProcessedFileStates
{
    /**
     * @return list<ActivationFileState>
     */
    public static function successStates(): array
    {
        if (config('activation.defer_erp_commit', true)) {
            return [ActivationFileState::Staged, ActivationFileState::Effected];
        }

        return [ActivationFileState::Effected];
    }

    public static function successStateValues(): array
    {
        return array_map(fn (ActivationFileState $state) => $state->value, self::successStates());
    }
}
