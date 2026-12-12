<?php

namespace App\Ai\Tools\PdvSettings;

use App\Ai\Catalog\PdvSettingsAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Platform\PdvSettingService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetPdvSettingsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly PdvSettingsAgentSchema $schema,
        private readonly PdvSettingService $pdvSettings,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna schema e valores atuais das configurações PDV.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.pdv_settings.view')) {
            return $error;
        }

        return $this->json([
            ...$this->schema->build(),
            'settings' => $this->pdvSettings->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
