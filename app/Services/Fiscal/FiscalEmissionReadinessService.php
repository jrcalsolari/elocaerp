<?php

namespace App\Services\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Services\Organization\CompanyOnboardingService;
use App\Support\Onboarding\CompanyModuleCatalog;

class FiscalEmissionReadinessService
{
    public function __construct(
        private CertificateA1Service $certificates,
        private CompanyOnboardingService $onboarding,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function summaryForInertia(): ?array
    {
        $branch = $this->onboarding->mainBranch();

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
