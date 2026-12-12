<?php

namespace App\Ai\Support;

use App\Ai\Tools\CreatePartnerTool;
use App\Ai\Tools\DeletePartnerTool;
use App\Ai\Tools\UpdatePartnerTool;
use App\Services\Partner\PartnerService;
use InvalidArgumentException;
use Laravel\Ai\Tools\Request;

class PartnerApprovalExecutor
{
    public function execute(array $approval, AiAssistantContext $context): array
    {
        $tool = $this->normalizeToolName($approval['tool'] ?? '');
        $arguments = $approval['arguments'] ?? [];
        $request = new Request($arguments, $approval['id'] ?? null);

        $resultJson = match ($tool) {
            'create_partner' => (new CreatePartnerTool(
                $context,
                app(PartnerPayloadValidator::class),
                app(PartnerLookupResolver::class),
                app(PartnerService::class),
            ))->handle($request),
            'update_partner' => (new UpdatePartnerTool(
                $context,
                app(PartnerPayloadValidator::class),
                app(PartnerLookupResolver::class),
                app(PartnerPartialUpdateMerger::class),
                app(PartnerService::class),
            ))->handle($request),
            'delete_partner' => (new DeletePartnerTool($context))->handle($request),
            default => throw new InvalidArgumentException("Tool não suportada: {$approval['tool']}"),
        };

        $decoded = json_decode((string) $resultJson, true);

        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Resposta inválida da tool.');
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    public function resultMessage(array $result, string $tool): string
    {
        if (isset($result['error']) && is_string($result['error'])) {
            return $result['error'];
        }

        $warnings = $result['warnings'] ?? [];

        if (is_array($warnings) && $warnings !== []) {
            return implode("\n", $warnings);
        }

        $name = $result['name'] ?? 'registro';

        return match ($this->normalizeToolName($tool)) {
            'create_partner' => "Parceiro {$name} cadastrado com sucesso.",
            'update_partner' => "Parceiro {$name} atualizado com sucesso.",
            'delete_partner' => "Parceiro {$name} excluído com sucesso.",
            default => 'Ação concluída com sucesso.',
        };
    }

    private function normalizeToolName(string $tool): string
    {
        return match ($tool) {
            'CreatePartnerTool' => 'create_partner',
            'UpdatePartnerTool' => 'update_partner',
            'DeletePartnerTool' => 'delete_partner',
            default => $tool,
        };
    }
}
