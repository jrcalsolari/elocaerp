<?php

namespace App\Ai\Tools;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesPartnerTool;
use App\Exceptions\DeletionBlockedException;
use App\Models\Partner;
use App\Services\Deletion\EntityDeletionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeletePartnerTool implements Approvable, Tool
{
    use AuthorizesPartnerTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Exclui parceiro. partner_id é UUID retornado por LookupPartnersTool (partners[].id). '
            .'Busque por nome ou documento antes se o usuário não souber o id. '
            .'Confirmação é pelo card/botão da UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('partners.delete')) {
            return $error;
        }

        $partnerId = (string) $request->string('partner_id');

        if (! Str::isUuid($partnerId)) {
            return $this->json([
                'error' => 'partner_id inválido. Use LookupPartnersTool e copie partners[0].id exatamente.',
            ]);
        }

        $partner = Partner::query()->find($partnerId);

        if (! $partner) {
            return $this->json(['error' => 'Parceiro não encontrado.']);
        }

        try {
            app(EntityDeletionService::class)->delete($partner);
        } catch (DeletionBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'partner_id' => $partner->id,
            'name' => $partner->name,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'partner_id' => $schema->string()->description('UUID do parceiro — obtido via LookupPartnersTool ou resposta anterior na conversa')->required(),
        ];
    }
}
