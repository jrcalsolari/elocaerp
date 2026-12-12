<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationFile;

final class ActivationEntityExtractionOrchestrator
{
    public function __construct(
        private readonly ActivationBranchWarehouseProposalService $branchWarehouse,
        private readonly ActivationReconciliationService $reconciliation,
        private readonly ActivationInstallmentProposalService $installments,
        private readonly ActivationCommercialProposalService $commercial,
        private readonly ActivationNatureProposalService $natures,
        private readonly ActivationPaymentMethodProposalService $paymentMethods,
        private readonly ActivationProductSupplierProposalService $productSuppliers,
    ) {}

    public function extractForFile(ActivationFile $file, string $branchRole): void
    {
        $normalized = $file->normalized;

        if (! is_array($normalized)) {
            return;
        }

        $this->branchWarehouse->proposeForFile($file, $normalized, $branchRole);
        $this->reconciliation->reconcileFile($file->fresh(), $branchRole);
        $this->productSuppliers->proposeForFile($file, $normalized, $branchRole);
        $this->paymentMethods->proposeForFile($file, $normalized);
        $this->installments->proposeForFile($file->fresh(), $branchRole);
        $this->commercial->proposeForFile($file->fresh(), $branchRole);
        $this->natures->proposeForProject($file->activation_project_id);
    }
}
