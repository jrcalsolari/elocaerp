<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;
use App\Support\Status\Handlers\AssetStatusHandler;

class AssetStatusModule extends TableBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::Asset;
    }

    public function group(): string
    {
        return self::GROUP_REGISTRY;
    }

    protected function table(): string
    {
        return 'assets';
    }

    public function baseHandler(): string
    {
        return AssetStatusHandler::class;
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('available', 'Disponível', Cat::Todo, [], ['reserved', 'maintenance', 'sold'], initial: true, color: 'green'),
            BaseState::make('reserved', 'Reservado', Cat::InProgress, [], ['available', 'allocated'], color: 'amber'),
            BaseState::make('allocated', 'Alocado', Cat::InProgress, [], ['reserved', 'with_client'], color: 'indigo'),
            BaseState::make('with_client', 'Com cliente', Cat::InProgress, [], ['maintenance', 'available'], color: 'blue'),
            BaseState::make('maintenance', 'Manutenção', Cat::InProgress, [], ['available'], color: 'amber'),
            BaseState::make('sold', 'Vendido', Cat::Done, [Cap::LocksEditing, Cap::Terminal], [], color: 'gray'),
        ];
    }
}
