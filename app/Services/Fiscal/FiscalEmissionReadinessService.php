<?php

namespace App\Services\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\FiscalNumberSequence;
use App\Services\Organization\CompanyOnboardingService;
use App\Support\Onboarding\CompanyModuleCatalog;

class FiscalEmissionReadinessService
{
    public function __construct(
        private CertificateA1Service $certificates,
        private CompanyOnboardingService $onboarding,
        private FiscalNumberingService $numbering,
    ) {}

    /**
     * O que falta para a filial emitir NFC-e no PDV (decisão de 2026-12-14: NFC-e por filial). Exige certificado A1
     * válido, CSC e ID do CSC e a numeração da NFC-e (série padrão) cadastrada no ambiente fiscal da filial, que
     * todos os caixas da filial compartilham. Usa a filial como está em memória, para validar o CSC recém-digitado.
     *
     * @return list<string>
     */
    public function nfcePdvGaps(Branch $branch): array
    {
        $gaps = array_values($this->certificates->setupRequirements($branch, FiscalDocumentType::Nfce));

        if ($this->nfceSequenceFor($branch) === null) {
            $gaps[] = sprintf(
                'Cadastre a numeração da NFC-e da filial (série %s, ambiente %s) em Configurações gerais → Numeração fiscal.',
                $this->numbering->defaultSeries(FiscalDocumentType::Nfce),
                ($branch->fiscal_environment ?? 'homologation') === 'production' ? 'produção' : 'homologação',
            );
        }

        return $gaps;
    }

    private function nfceSequenceFor(Branch $branch): ?FiscalNumberSequence
    {
        if (! $branch->exists) {
            return null;
        }

        return FiscalNumberSequence::query()
            ->where('branch_id', $branch->id)
            ->where('type', FiscalDocumentType::Nfce->value)
            ->where('series', $this->numbering->defaultSeries(FiscalDocumentType::Nfce))
            ->where('environment', $branch->fiscal_environment ?? 'homologation')
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function summaryForInertia(): ?array
    {
        return $this->summaryForBranch($this->onboarding->mainBranch());
    }

    /**
     * Pendências fiscais da filial que emite o documento (QA2-COM-056, RN-FAT-04): a venda, a O.S. e o monitor
     * fiscal avisam e travam pela filial do documento, não pela filial principal. Sem filial, vale a principal.
     *
     * @return array<string, mixed>|null
     */
    public function summaryForDocumentBranch(?string $branchId): ?array
    {
        $branch = filled($branchId) ? Branch::query()->find($branchId) : null;
        $summary = $this->summaryForBranch($branch ?? $this->onboarding->mainBranch());

        if ($summary === null || $summary['gaps'] === []) {
            return $summary;
        }

        $user = auth()->user();
        $summary['can_configure'] = $user !== null
            && ($user->can('settings.company-modules.update') || $user->can('branches.certificate'));

        return $summary;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function summaryForBranch(?Branch $branch): ?array
    {
        if ($branch === null) {
            return null;
        }

        $types = $this->relevantDocumentTypes();

        if ($types === []) {
            return null;
        }

        return [
            'branch_id' => $branch->id,
            'branch_name' => $branch->name,
            'gaps' => $this->aggregateGaps($branch, $types),
        ];
    }

    /**
     * @return list<array{code: string, message: string, action_route: string, action_label: string, document_types: list<string>}>
     */
    public function gapsForType(Branch $branch, FiscalDocumentType $type): array
    {
        return $this->mapRequirementErrors($branch, [$type]);
    }

    /**
     * @param  list<FiscalDocumentType>  $types
     * @return list<array{code: string, message: string, action_route: string, action_label: string, document_types: list<string>}>
     */
    private function aggregateGaps(Branch $branch, array $types): array
    {
        return $this->mapRequirementErrors($branch, $types);
    }

    /**
     * @param  list<FiscalDocumentType>  $types
     * @return list<array{code: string, message: string, action_route: string, action_label: string, document_types: list<string>}>
     */
    private function mapRequirementErrors(Branch $branch, array $types): array
    {
        /** @var array<string, array{code: string, message: string, action_route: string, action_label: string, document_types: list<string>}> $merged */
        $merged = [];

        foreach ($types as $type) {
            foreach ($this->certificates->setupRequirements($branch, $type) as $key => $message) {
                $code = $this->gapCodeFromKey($key);

                if (! isset($merged[$code])) {
                    $merged[$code] = [
                        'code' => $code,
                        'message' => $message,
                        'action_route' => $this->actionRouteForGap($code),
                        'action_label' => $this->actionLabelForGap($code),
                        'document_types' => [],
                    ];
                }

                if (! in_array($type->value, $merged[$code]['document_types'], true)) {
                    $merged[$code]['document_types'][] = $type->value;
                }
            }
        }

        return array_values($merged);
    }

    /**
     * @return list<FiscalDocumentType>
     */
    private function relevantDocumentTypes(): array
    {
        $enabled = $this->onboarding->enabledModules();

        if ($enabled === null) {
            return [
                FiscalDocumentType::Nfe,
                FiscalDocumentType::Nfce,
                FiscalDocumentType::Nfse,
            ];
        }

        $types = [];

        if (in_array(CompanyModuleCatalog::MODULE_NFE, $enabled, true)) {
            $types[] = FiscalDocumentType::Nfe;
        }

        if (in_array(CompanyModuleCatalog::MODULE_NFCE, $enabled, true)) {
            $types[] = FiscalDocumentType::Nfce;
        }

        if (in_array(CompanyModuleCatalog::MODULE_NFSE, $enabled, true)) {
            $types[] = FiscalDocumentType::Nfse;
        }

        return $types;
    }

    private function gapCodeFromKey(string $key): string
    {
        return match ($key) {
            'branch.certificate', 'certificate' => 'certificate',
            'branch.csc' => 'csc',
            'branch.municipal_registration' => 'municipal_registration',
            default => $key,
        };
    }

    private function actionRouteForGap(string $code): string
    {
        return match ($code) {
            'certificate' => 'settings.company-modules.index',
            'csc', 'municipal_registration' => 'settings.company-modules.index',
            default => 'branches.index',
        };
    }

    private function actionLabelForGap(string $code): string
    {
        return match ($code) {
            'certificate' => 'Configurar certificado digital',
            'csc' => 'Informar CSC do cupom',
            'municipal_registration' => 'Informar inscrição municipal',
            default => 'Abrir configurações da filial',
        };
    }
}
