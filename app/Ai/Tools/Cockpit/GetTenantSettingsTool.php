<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\TenantSetting;
use App\Services\Organization\TenantSettingService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetTenantSettingsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Configurações públicas do tenant: timezone, moeda (BRL), flags em TenantSetting e identificação da empresa. '
            .'Use quando precisar confirmar timezone/moeda ou parâmetros de configuração antes de interpretar datas ou valores. '
            .'Somente leitura. Retorno: { tenant, timezone, currency, settings: { key: value } }. '
            .'Para data/hora exata do momento use GetCurrentContextTool.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.users.manage')) {
            return $error;
        }

        $tenant = tenancy()->initialized ? tenant() : null;
        $settings = TenantSetting::query()->get(['key', 'value']);

        return $this->json([
            'tenant' => $tenant ? [
                'id' => $tenant->getKey(),
                'name' => $tenant->name ?? $tenant->getKey(),
            ] : null,
            'timezone' => app(TenantSettingService::class)->timezone(),
            'currency' => 'BRL',
            'settings' => $settings->mapWithKeys(fn ($row) => [$row->key => $row->value])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
