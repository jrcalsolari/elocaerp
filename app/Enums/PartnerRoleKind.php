<?php

namespace App\Enums;

use App\Support\Partner\PartnerRoleFieldSchema;

enum PartnerRoleKind: string
{
    case Lead = 'leads';
    case Client = 'clients';
    case Supplier = 'suppliers';
    case Carrier = 'carriers';
    case Employee = 'employees';
    case Representative = 'representatives';

    public function flagColumn(): string
    {
        return match ($this) {
            self::Lead => 'is_lead',
            self::Client => 'is_client',
            self::Supplier => 'is_supplier',
            self::Carrier => 'is_carrier',
            self::Employee => 'is_employee',
            self::Representative => 'is_representative',
        };
    }

    public function serviceRoleKey(): string
    {
        return match ($this) {
            self::Lead => 'lead',
            self::Client => 'client',
            self::Supplier => 'supplier',
            self::Carrier => 'carrier',
            self::Employee => 'employee',
            self::Representative => 'representative',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Lead => 'Leads',
            self::Client => 'Clientes',
            self::Supplier => 'Fornecedores',
            self::Carrier => 'Transportadoras',
            self::Employee => 'Funcionários',
            self::Representative => 'Representantes',
        };
    }

    public function labelSingular(): string
    {
        return match ($this) {
            self::Lead => 'Lead',
            self::Client => 'Cliente',
            self::Supplier => 'Fornecedor',
            self::Carrier => 'Transportadora',
            self::Employee => 'Funcionário',
            self::Representative => 'Representante',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Lead => 'user-clock',
            self::Client => 'user-check',
            self::Supplier => 'truck-field',
            self::Carrier => 'truck',
            self::Employee => 'id-badge',
            self::Representative => 'handshake',
        };
    }

    public function permissionPrefix(): string
    {
        return 'partners.'.$this->value;
    }

    public function permission(string $action): string
    {
        return $this->permissionPrefix().'.'.$action;
    }

    public function indexRoute(): string
    {
        return "partners.{$this->value}.index";
    }

    public function storeRoute(): string
    {
        return "partners.{$this->value}.store";
    }

    public function updateRoute(): string
    {
        return "partners.{$this->value}.update";
    }

    public function destroyRoute(): string
    {
        return "partners.{$this->value}.destroy";
    }

    public function exportRoute(): string
    {
        return "partners.{$this->value}.export";
    }

    /**
     * @return array<string, mixed>
     */
    public function toFrontend(): array
    {
        return [
            'kind' => $this->value,
            'flag' => $this->flagColumn(),
            'roleKey' => $this->serviceRoleKey(),
            'label' => $this->label(),
            'labelSingular' => $this->labelSingular(),
            'icon' => $this->icon(),
            'indexRoute' => $this->indexRoute(),
            'storeRoute' => $this->storeRoute(),
            'updateRoute' => $this->updateRoute(),
            'destroyRoute' => $this->destroyRoute(),
            'exportRoute' => $this->exportRoute(),
            'convertToClientRoute' => $this === self::Lead ? 'partners.leads.convert-to-client' : null,
            'fieldSchema' => PartnerRoleFieldSchema::for($this),
        ];
    }

    public static function fromIndexRoute(?string $routeName): ?self
    {
        if (! $routeName || ! str_starts_with($routeName, 'partners.')) {
            return null;
        }

        foreach (self::cases() as $kind) {
            if ($routeName === $kind->indexRoute()) {
                return $kind;
            }
        }

        return null;
    }
}
