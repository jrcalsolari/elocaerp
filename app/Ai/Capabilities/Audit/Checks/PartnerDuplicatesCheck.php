<?php

namespace App\Ai\Capabilities\Audit\Checks;

use App\Ai\Capabilities\Audit\AuditCheck;
use App\Ai\Capabilities\Audit\AuditResult;
use App\Ai\Capabilities\CapabilityScope;
use App\Models\Partner;
use App\Services\Partner\PartnerService;

/**
 * Parceiro aberto com cadastros duplicados por documento, e-mail ou telefone (mesma regra da tela de mesclagem).
 */
class PartnerDuplicatesCheck implements AuditCheck
{
    public function __construct(private readonly PartnerService $partners) {}

    public function key(): string
    {
        return 'audit.partner_duplicates';
    }

    public function label(): string
    {
        return 'Cadastro duplicado (documento, e-mail ou telefone)';
    }

    public function permission(): string
    {
        return 'partners.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->hasRecord('partner');
    }

    public function run(CapabilityScope $scope): AuditResult
    {
        $partner = Partner::query()->find($scope->recordId('partner'));

        if ($partner === null) {
            return AuditResult::passed($this, 'Parceiro indisponível para análise.');
        }

        $duplicates = $this->partners->detectDuplicates($partner);

        if ($duplicates->isEmpty()) {
            return AuditResult::passed($this, 'Nenhum outro cadastro com o mesmo documento, e-mail ou telefone.');
        }

        return AuditResult::failed(
            $this,
            "{$duplicates->count()} cadastro(s) com o mesmo documento, e-mail ou telefone deste parceiro.",
            'medium',
            $duplicates->count(),
            $duplicates->map(fn (Partner $duplicate) => ['entity_type' => 'partner', 'id' => $duplicate->id, 'label' => (string) $duplicate->name])->values()->all(),
            ['tool' => 'MergePartnersTool', 'label' => 'Mesclar o duplicado neste cadastro'],
        );
    }
}
