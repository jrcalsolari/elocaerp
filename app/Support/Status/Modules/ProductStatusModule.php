<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;

class ProductStatusModule extends TableBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::Product;
    }

    public function group(): string
    {
        return self::GROUP_REGISTRY;
    }

    public function recordsHistory(): bool
    {
        return false;
    }

    protected function table(): string
    {
        return 'products';
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('active', 'Ativo', Cat::InProgress, initial: true, color: 'green'),
            BaseState::make('inactive', 'Inativo', Cat::Done, color: 'gray'),
        ];
    }
}
