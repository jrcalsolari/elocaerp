<?php

declare(strict_types=1);

namespace App\Support\Import\Entities;

use App\Enums\PartnerRoleKind;
use App\Services\Integrations\Inbound\Targets\PartnerRoleTarget;
use Illuminate\Database\Eloquent\Model;

/**
 * Importação na tela "Todos os parceiros": os papéis (flags is_*) vêm do próprio arquivo;
 * sem nenhum papel marcado, o parceiro entra como cliente.
 */
final class AllPartnersTarget extends PartnerRoleTarget
{
    private const FLAG_ROLES = [
        'is_client' => 'client',
        'is_lead' => 'lead',
        'is_supplier' => 'supplier',
        'is_carrier' => 'carrier',
        'is_representative' => 'representative',
        'is_employee' => 'employee',
    ];

    public function __construct()
    {
        parent::__construct(PartnerRoleKind::Client);
    }

    public function hiddenFields(): array
    {
        return array_values(array_diff(parent::hiddenFields(), array_keys(self::FLAG_ROLES)));
    }

    public function forcedValues(): array
    {
        return [];
    }

    public function preparePayload(array $payload, ?Model $existing): array
    {
        $payload = parent::preparePayload($payload, $existing);
        $roles = [];

        foreach (self::FLAG_ROLES as $flag => $role) {
            if (filter_var($payload[$flag] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $roles[] = $role;
            }
        }

        if ($roles === [] && $existing === null) {
            $payload['is_client'] = true;
            $roles = ['client'];
        }

        if ($roles !== []) {
            $payload['roles'] = $roles;
        }

        return $payload;
    }

    public function permission(): string
    {
        return 'partners.create';
    }
}
