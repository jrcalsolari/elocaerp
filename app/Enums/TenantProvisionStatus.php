<?php

namespace App\Enums;

enum TenantProvisionStatus: string
{
    case Pending = 'pending';
    case Provisioning = 'provisioning';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Na fila',
            self::Provisioning => 'Criando banco',
            self::Ready => 'Pronta',
            self::Failed => 'Falhou',
        };
    }

    public function isBusy(): bool
    {
        return $this === self::Pending || $this === self::Provisioning;
    }
}
