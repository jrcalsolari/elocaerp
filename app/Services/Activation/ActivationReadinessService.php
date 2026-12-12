<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFileState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Models\Branch;
use App\Models\Product;
use App\Support\Onboarding\CompanyModuleCatalog;
use App\Support\Onboarding\CompanyModules;

final class ActivationReadinessService
{
    /**
     * @return array<string, mixed>
     */
    public function checklist(ActivationProject $project): array
    {
        $items = [];

        $branchOk = Branch::query()->where('active', true)->whereNotNull('document_digits')->exists();
        $items[] = [
            'key' => 'branch_cnpj',
            'label' => 'Filial com CNPJ cadastrado',
            'required' => true,
            'done' => $branchOk,
        ];

        $pendingPartners = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('kind', 'partner')
            ->where('status', ActivationProposalStatus::Pending)
            ->count();

        $items[] = [
            'key' => 'partners',
            'label' => 'Parceiros revisados ou aprovados',
            'required' => true,
            'done' => $pendingPartners === 0,
            'detail' => $pendingPartners > 0 ? "{$pendingPartners} pendente(s)" : null,
        ];

        $pendingProducts = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('kind', 'product')
            ->where('status', ActivationProposalStatus::Pending)
            ->count();

        $items[] = [
            'key' => 'products',
            'label' => 'Produtos revisados ou aprovados',
            'required' => true,
            'done' => $pendingProducts === 0,
            'detail' => $pendingProducts > 0 ? "{$pendingProducts} pendente(s)" : null,
        ];

        $needsStock = CompanyModules::has(CompanyModuleCatalog::MODULE_STOCK)
            && Product::query()->where('tracks_stock', true)->exists();
        $items[] = [
            'key' => 'stock',
            'label' => 'Posição de estoque inicial',
            'required' => $needsStock,
            'done' => ! $needsStock,
            'detail' => $needsStock ? 'Fora do escopo desta entrega — confirme manualmente' : 'Não aplicável',
        ];

        $needsRental = CompanyModules::has(CompanyModuleCatalog::MODULE_RENTALS)
            && Product::query()->where('rental_enabled', true)->exists();
        $rentalDone = ! $needsRental || $project->rental_confirmed;

        $items[] = [
            'key' => 'rental',
            'label' => 'Confirmação de bem, série e contrato (locação)',
            'required' => $needsRental,
            'done' => $rentalDone,
        ];

        $effected = ActivationFile::query()
            ->where('activation_project_id', $project->id)
            ->where('state', ActivationFileState::Effected)
            ->count();

        $pendingTitles = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('kind', 'financial_title')
            ->where('status', ActivationProposalStatus::Pending)
            ->count();

        $pendingCommercial = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('kind', 'commercial_document')
            ->where('status', ActivationProposalStatus::Pending)
            ->count();

        $commercialRequired = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('kind', 'commercial_document')
            ->exists();

        $items[] = [
            'key' => 'commercial_documents',
            'label' => 'Documentos comerciais históricos revisados',
            'required' => $commercialRequired,
            'done' => $pendingCommercial === 0,
            'detail' => $pendingCommercial > 0 ? "{$pendingCommercial} pendente(s)" : ($commercialRequired ? 'Decididos' : 'Nenhum sugerido'),
        ];

        $conflicts = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->where('match_status', 'conflict')
            ->count();

        $items[] = [
            'key' => 'conflicts',
            'label' => 'Conflitos de conciliação resolvidos',
            'required' => $conflicts > 0,
            'done' => $conflicts === 0,
            'detail' => $conflicts > 0 ? "{$conflicts} em aberto" : null,
        ];

        $items[] = [
            'key' => 'financial_titles',
            'label' => 'Títulos sugeridos revisados',
            'required' => $pendingTitles > 0,
            'done' => $pendingTitles === 0,
            'detail' => $pendingTitles > 0 ? "{$pendingTitles} pendente(s)" : 'Nenhum título sugerido',
        ];

        $items[] = [
            'key' => 'history',
            'label' => 'Documentos históricos efetivados',
            'required' => true,
            'done' => $effected > 0,
            'detail' => "{$effected} arquivo(s)",
        ];

        $ready = collect($items)->every(fn (array $row) => ! $row['required'] || $row['done']);

        return [
            'items' => $items,
            'ready' => $ready,
            'signature_disclaimer' => 'A assinatura digital dos arquivos enviados não foi validada nesta importação.',
        ];
    }
}
