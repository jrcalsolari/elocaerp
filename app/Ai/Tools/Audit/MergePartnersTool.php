<?php

namespace App\Ai\Tools\Audit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Mescla um cadastro duplicado no cadastro principal pelo mesmo serviço da tela de parceiros. Sempre pede confirmação.
 */
class MergePartnersTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    private const PERMISSION = 'partners.create';

    public function __construct(private readonly PartnerService $partners) {}

    public function description(): Stringable|string
    {
        return 'Mescla o cadastro duplicado (duplicate_partner_id) no principal (target_partner_id): o duplicado fica marcado como mesclado. '
            .'Exige confirmação na UI. Só use com duplicidade apontada pela auditoria.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission(self::PERMISSION)) {
            return $error;
        }

        $pair = $this->pair($request);

        if (is_string($pair)) {
            return $this->json(['error' => $pair]);
        }

        [$target, $duplicate] = $pair;
        $this->partners->merge($target, $duplicate);

        return $this->json([
            'success' => true,
            'partner_id' => $target->id,
            'name' => $target->name,
            'ui_actions' => [['type' => 'reload_list']],
        ]);
    }

    protected function needsApproval(Request $request): Approval|bool
    {
        if ($this->checkPermission(self::PERMISSION) !== null || is_string($this->pair($request))) {
            return false;
        }

        return Approval::required('Aguardando confirmação para mesclar os cadastros.');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'target_partner_id' => $schema->string()->description('UUID do cadastro que permanece')->required(),
            'duplicate_partner_id' => $schema->string()->description('UUID do cadastro duplicado que será mesclado')->required(),
        ];
    }

    /**
     * @return array{0: Partner, 1: Partner}|string
     */
    private function pair(Request $request): array|string
    {
        $targetId = (string) $request->string('target_partner_id');
        $duplicateId = (string) $request->string('duplicate_partner_id');

        if (! Str::isUuid($targetId) || ! Str::isUuid($duplicateId) || $targetId === $duplicateId) {
            return 'Informe dois cadastros diferentes.';
        }

        $target = Partner::query()->whereNull('merged_into_id')->find($targetId);
        $duplicate = Partner::query()->whereNull('merged_into_id')->find($duplicateId);

        if ($target === null || $duplicate === null) {
            return 'Cadastro não encontrado ou já mesclado.';
        }

        return [$target, $duplicate];
    }
}
