<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Models\Branch;
use App\Models\Ncm;
use App\Models\OperationNature;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\TaxGroup;
use App\Services\Fiscal\TaxEngineService;
use App\Support\Activation\ActivationProcessedFileStates;
use App\Support\Brazilian\BrazilianInputNormalizer;
use App\Support\UniqueKeyNormalizer;
use Illuminate\Support\Str;

final class ActivationFiscalAuditService
{
    private const MONEY_TOLERANCE = 0.05;

    private const RATE_TOLERANCE = 0.01;

    private const MAX_STORED_FINDINGS = 80;

    public function __construct(
        private readonly ActivationBranchResolver $branches,
        private readonly TaxEngineService $taxEngine,
        private readonly ActivationXmlIntrinsicAuditService $xmlIntrinsic,
    ) {}

    /**
     * @return array{
     *     findings: list<array<string, mixed>>,
     *     stats: array<string, int>,
     *     prerequisites: list<string>
     * }
     */
    public function auditProject(ActivationProject $project): array
    {
        $findings = $this->collectStoredIntrinsicFindings($project);
        $prerequisites = [];
        $stats = [
            'files_audited' => 0,
            'items_compared' => 0,
            'items_skipped_prerequisites' => 0,
            'high' => 0,
            'medium' => 0,
            'low' => 0,
            'info' => 0,
        ];

        foreach ($findings as $finding) {
            $this->bumpSeverity($stats, (string) ($finding['severity'] ?? 'info'));
        }

        $prerequisiteCounts = [
            'unresolved_product_items' => 0,
            'unresolved_product_files' => 0,
            'missing_branch_files' => 0,
            'missing_nature_items' => 0,
        ];

        /** @var array<string, array{id: string, name: string, files: int, findings: int}> $branchStats */
        $branchStats = [];

        $files = $project->files()
            ->whereIn('state', ActivationProcessedFileStates::successStates())
            ->get();

        foreach ($files as $file) {
            $normalized = $file->normalized;

            if (! is_array($normalized)) {
                continue;
            }

            $stats['files_audited']++;

            $branchResolution = $this->branches->resolveForDocument($normalized);
            $branch = $branchResolution['branch'];

            if ($branch === null) {
                $prerequisiteCounts['missing_branch_files']++;
                $prerequisites[] = 'branch';

                continue;
            }

            $branchKey = (string) $branch->id;

            if (! isset($branchStats[$branchKey])) {
                $branchStats[$branchKey] = [
                    'id' => $branchKey,
                    'name' => (string) $branch->name,
                    'files' => 0,
                    'findings' => 0,
                ];
            }

            $branchStats[$branchKey]['files']++;

            $issuer = $normalized['participants']['issuer'] ?? [];
            $destinationState = $this->resolveDestinationState($normalized, $branchResolution['role'] ?? null);
            $fileHadUnresolvedProduct = false;

            foreach ($normalized['items'] ?? [] as $item) {
                $stats['items_compared']++;
                $itemNumber = (int) ($item['item_number'] ?? 0);
                $product = $this->resolveProduct($project, $file, $item, $issuer);

                if ($product === null) {
                    $prerequisiteCounts['unresolved_product_items']++;
                    $stats['items_skipped_prerequisites']++;
                    $fileHadUnresolvedProduct = true;
                    $prerequisites[] = 'product';

                    continue;
                }

                if ($product->default_tax_group_id === null) {
                    $xmlIcmsHint = $this->extractXmlTax($item, 'ICMS');

                    $finding = $this->makeFinding(
                        $file,
                        $itemNumber,
                        'missing_tax_group',
                        'medium',
                        'Produto sem grupo tributário',
                        'O produto não possui grupo tributário padrão para simulação.',
                        array_filter([
                            'product_id' => $product->id,
                            'product_name' => $product->name,
                            'cst' => $item['cst_icms'] ?? $xmlIcmsHint['cst'] ?? null,
                            'rate' => $xmlIcmsHint['rate'] ?? null,
                        ], fn ($v) => $v !== null && $v !== ''),
                        null,
                        'link_tax_group',
                    );
                    $findings[] = $finding;
                    $this->bumpSeverity($stats, 'medium');

                    continue;
                }

                $taxGroup = TaxGroup::query()->find($product->default_tax_group_id);
                $operationNatureId = $this->resolveOperationNatureId($project, $file, (string) ($item['cfop'] ?? ''));

                if ($operationNatureId === null && ($item['cfop'] ?? '') !== '') {
                    $prerequisiteCounts['missing_nature_items']++;
                }

                $engineInput = $this->buildEngineInput($item, $branch, $taxGroup, $destinationState, $operationNatureId, $normalized);
                $engine = $this->taxEngine->calculate($engineInput);
                $legacy = $engine['legacy'] ?? [];

                $xmlIcms = $this->extractXmlTax($item, 'ICMS');
                $engineIcms = $legacy['icms'] ?? [];

                if ($xmlIcms !== null) {
                    $this->compareTaxBlock(
                        $findings,
                        $stats,
                        $file,
                        $itemNumber,
                        'icms',
                        $xmlIcms,
                        $engineIcms,
                        (string) ($item['cst_icms'] ?? $engineIcms['cst'] ?? ''),
                        $product,
                        $taxGroup,
                    );
                }

                foreach (['PIS' => 'pis', 'COFINS' => 'cofins'] as $xmlCode => $engineKey) {
                    $xmlTax = $this->extractXmlTax($item, $xmlCode);
                    $engineTax = $legacy[$engineKey] ?? null;

                    if ($xmlTax === null || $engineTax === null) {
                        continue;
                    }

                    $this->compareTaxBlock(
                        $findings,
                        $stats,
                        $file,
                        $itemNumber,
                        $engineKey,
                        $xmlTax,
                        $engineTax,
                        null,
                        $product,
                        $taxGroup,
                    );
                }
            }

            if ($fileHadUnresolvedProduct) {
                $prerequisiteCounts['unresolved_product_files']++;
            }
        }

        if ($prerequisiteCounts['unresolved_product_items'] > 0) {
            $findings[] = $this->makeAggregateFinding(
                'prerequisite_product',
                'info',
                'Produtos ainda não gravados no ERP',
                sprintf(
                    '%d item(ns) em %d nota(s) ainda não existem no cadastro. O diagnóstico usa o XML emitido e já corrige as propostas; a confirmação fica na etapa Propostas.',
                    $prerequisiteCounts['unresolved_product_items'],
                    $prerequisiteCounts['unresolved_product_files'],
                ),
                $prerequisiteCounts,
            );
            $this->bumpSeverity($stats, 'info');
        }

        if ($prerequisiteCounts['missing_branch_files'] > 0) {
            $findings[] = $this->makeAggregateFinding(
                'prerequisite_branch',
                'info',
                'Filiais não identificadas',
                sprintf(
                    '%d nota(s) sem filial do tenant como emitente/destinatário. A proposta de filial já segue para confirmação.',
                    $prerequisiteCounts['missing_branch_files'],
                ),
                ['files' => $prerequisiteCounts['missing_branch_files']],
            );
            $this->bumpSeverity($stats, 'info');
        }

        if ($prerequisiteCounts['missing_nature_items'] > 0) {
            $findings[] = $this->makeAggregateFinding(
                'prerequisite_nature',
                'info',
                'Naturezas de operação ausentes',
                sprintf(
                    '%d item(ns) com CFOP sem natureza compatível no cadastro. A proposta de natureza já segue para confirmação.',
                    $prerequisiteCounts['missing_nature_items'],
                ),
                ['items' => $prerequisiteCounts['missing_nature_items']],
            );
            $this->bumpSeverity($stats, 'info');
        }

        $prerequisites = array_values(array_unique($prerequisites));

        $stats['branches'] = array_values($branchStats);
        $stats['prerequisite_counts'] = $prerequisiteCounts;
        $stats['findings_total'] = count($findings);
        $stats['findings_stored'] = min(count($findings), self::MAX_STORED_FINDINGS);

        $coverage = $prerequisiteCounts['unresolved_product_items'] > 0 || $prerequisiteCounts['missing_branch_files'] > 0
            ? 'xml_intrinsic_only'
            : 'tax_comparison';

        return [
            'findings' => array_slice($findings, 0, self::MAX_STORED_FINDINGS),
            'stats' => $stats,
            'prerequisites' => $prerequisites,
            'coverage' => $coverage,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectStoredIntrinsicFindings(ActivationProject $project): array
    {
        $collected = [];

        $project->files()
            ->whereIn('state', ActivationProcessedFileStates::successStates())
            ->orderBy('created_at')
            ->each(function (ActivationFile $file) use (&$collected): void {
                $stored = $file->classification['xml_intrinsic_findings'] ?? [];

                if (! is_array($stored)) {
                    return;
                }

                foreach ($stored as $finding) {
                    if (is_array($finding)) {
                        $collected[] = $finding;
                    }
                }
            });

        return $collected;
    }

    /**
     * @param  array<string, int>  $context
     * @return array<string, mixed>
     */
    private function makeAggregateFinding(
        string $code,
        string $severity,
        string $title,
        string $message,
        array $context,
    ): array {
        return [
            'id' => (string) Str::uuid(),
            'code' => $code,
            'severity' => $severity,
            'title' => $title,
            'message' => $message,
            'activation_file_id' => null,
            'item_number' => null,
            'phase' => 'aggregate',
            'context' => $context,
        ];
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    private function resolveDestinationState(array $normalized, ?string $branchRole): string
    {
        $issuer = $normalized['participants']['issuer'] ?? [];
        $recipient = $normalized['participants']['recipient'] ?? [];
        $counterparty = $branchRole === 'issuer' ? $recipient : $issuer;
        $state = $counterparty['address']['state'] ?? $counterparty['address']['uf'] ?? null;

        if (is_string($state) && strlen($state) === 2) {
            return strtoupper($state);
        }

        return 'SP';
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $issuer
     */
    private function resolveProduct(
        ActivationProject $project,
        ActivationFile $file,
        array $item,
        array $issuer,
    ): ?Product {
        $gtinKey = UniqueKeyNormalizer::normalizeGtin($item['barcode'] ?? null);

        if ($gtinKey !== null) {
            $product = Product::query()->where('gtin_key', $gtinKey)->first();

            if ($product !== null) {
                return $product;
            }
        }

        $supplierDigits = BrazilianInputNormalizer::digitsOnly($issuer['document'] ?? null);
        $supplier = $supplierDigits
            ? Partner::query()->where('document_digits', $supplierDigits)->first()
            : null;

        if ($supplier !== null && ($item['supplier_code'] ?? '') !== '') {
            $link = ProductSupplier::query()
                ->where('partner_id', $supplier->id)
                ->where('supplier_sku', (string) $item['supplier_code'])
                ->first();

            if ($link?->product !== null) {
                return $link->product;
            }
        }

        $naturalKey = 'product:'.($gtinKey ?? 'line:'.($item['item_number'] ?? $file->id));

        $approved = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('kind', ActivationProposalKind::Product)
            ->where('status', ActivationProposalStatus::Approved)
            ->where('subject_type', Product::class)
            ->where(function ($query) use ($naturalKey, $file): void {
                $query->where('natural_key', $naturalKey)
                    ->orWhere('activation_file_id', $file->id);
            })
            ->latest()
            ->first();

        if ($approved?->subject_id) {
            return Product::query()->find($approved->subject_id);
        }

        return null;
    }

    private function resolveOperationNatureId(ActivationProject $project, ActivationFile $file, string $cfop): ?string
    {
        $approved = ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('kind', ActivationProposalKind::OperationNature)
            ->where('status', ActivationProposalStatus::Approved)
            ->where('subject_type', OperationNature::class)
            ->latest()
            ->value('subject_id');

        if ($approved !== null) {
            return (string) $approved;
        }

        if ($cfop === '') {
            return null;
        }

        return OperationNature::query()
            ->where('active', true)
            ->where(function ($query) use ($cfop): void {
                $query->where('cfop_internal', $cfop)
                    ->orWhere('cfop_interstate', $cfop);
            })
            ->value('id');
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function buildEngineInput(
        array $item,
        Branch $branch,
        ?TaxGroup $taxGroup,
        string $destinationState,
        ?string $operationNatureId,
        array $normalized,
    ): array {
        $issueDate = $normalized['document']['issue_date'] ?? now()->toDateString();
        $ncmDigits = Ncm::normalizeCode((string) ($item['ncm'] ?? ''));

        return [
            'branch_id' => $branch->id,
            'tax_group_id' => $taxGroup?->id,
            'operation_nature_id' => $operationNatureId,
            'destination_state' => $destinationState,
            'competence_date' => $issueDate,
            'operation_type' => 'purchase',
            'lines' => [
                [
                    'type' => 'goods',
                    'amount' => (float) ($item['total'] ?? 0),
                    'ncm' => $ncmDigits,
                    'description' => $item['description'] ?? '',
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function extractXmlTax(array $item, string $code): ?array
    {
        foreach ($item['taxes'] ?? [] as $tax) {
            if (strtoupper((string) ($tax['tax_code'] ?? '')) === strtoupper($code)) {
                return [
                    'rate' => (float) ($tax['rate'] ?? 0),
                    'amount' => (float) ($tax['amount'] ?? 0),
                    'base' => (float) ($tax['base_amount'] ?? 0),
                    'groups' => $tax['groups'] ?? [],
                ];
            }
        }

        if (strtoupper($code) === 'ICMS' && isset($item['cst_icms'])) {
            return [
                'rate' => 0.0,
                'amount' => 0.0,
                'base' => (float) ($item['total'] ?? 0),
                'cst' => (string) $item['cst_icms'],
            ];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $xml
     * @param  array<string, mixed>  $engine
     * @param  list<array<string, mixed>>  $findings
     * @param  array<string, int>  $stats
     */
    private function compareTaxBlock(
        array &$findings,
        array &$stats,
        ActivationFile $file,
        int $itemNumber,
        string $taxKey,
        array $xml,
        array $engine,
        ?string $xmlCst,
        Product $product,
        ?TaxGroup $taxGroup,
    ): void {
        $xmlRate = (float) ($xml['rate'] ?? 0);
        $engineRate = (float) ($engine['rate'] ?? 0);
        $xmlAmount = (float) ($xml['amount'] ?? 0);
        $engineAmount = (float) ($engine['amount'] ?? 0);
        $engineCst = (string) ($engine['cst'] ?? '');

        $rateMismatch = abs($xmlRate - $engineRate) > self::RATE_TOLERANCE && ($xmlRate > 0 || $engineRate > 0);
        $amountMismatch = abs($xmlAmount - $engineAmount) > self::MONEY_TOLERANCE && ($xmlAmount > 0 || $engineAmount > 0);

        $cstSource = $xmlCst ?? ($xml['groups']['CST'] ?? $xml['groups']['CSOSN'] ?? null);
        $cstMismatch = is_string($cstSource) && $cstSource !== '' && $engineCst !== ''
            && ! $this->cstCompatible((string) $cstSource, $engineCst);

        if (! $rateMismatch && ! $amountMismatch && ! $cstMismatch) {
            return;
        }

        $severity = $amountMismatch && $xmlAmount > $engineAmount ? 'high' : 'medium';

        $findings[] = $this->makeFinding(
            $file,
            $itemNumber,
            $taxKey.'_mismatch',
            $severity,
            strtoupper($taxKey).' divergente (XML × motor)',
            sprintf(
                'Item %d: XML alíquota %.2f%% valor R$ %.2f; motor alíquota %.2f%% valor R$ %.2f.',
                $itemNumber,
                $xmlRate,
                $xmlAmount,
                $engineRate,
                $engineAmount,
            ),
            [
                'rate' => $xmlRate,
                'amount' => $xmlAmount,
                'cst' => $cstSource,
            ],
            [
                'rate' => $engineRate,
                'amount' => $engineAmount,
                'cst' => $engineCst,
                'tax_group_id' => $taxGroup?->id,
                'tax_group_name' => $taxGroup?->name,
                'product_id' => $product->id,
            ],
            'tax_group_or_rules',
        );

        $this->bumpSeverity($stats, $severity);
    }

    private function cstCompatible(string $xmlCst, string $engineCst): bool
    {
        $xmlCst = str_pad(preg_replace('/\D/', '', $xmlCst) ?? '', 2, '0', STR_PAD_LEFT);
        $engineCst = str_pad(preg_replace('/\D/', '', $engineCst) ?? '', 2, '0', STR_PAD_LEFT);

        return $xmlCst === $engineCst;
    }

    /**
     * @param  array<string, mixed>|null  $xml
     * @param  array<string, mixed>|null  $engine
     * @return array<string, mixed>
     */
    private function makeFinding(
        ActivationFile $file,
        ?int $itemNumber,
        string $code,
        string $severity,
        string $title,
        string $message,
        ?array $xml,
        ?array $engine,
        string $hypothesis,
    ): array {
        return [
            'id' => (string) Str::uuid(),
            'code' => $code,
            'severity' => $severity,
            'title' => $title,
            'message' => $message,
            'activation_file_id' => $file->id,
            'item_number' => $itemNumber,
            'document_number' => $file->normalized['document']['number'] ?? null,
            'xml' => $xml,
            'engine' => $engine,
            'hypothesis' => $hypothesis,
        ];
    }

    /**
     * @param  array<string, int>  $stats
     */
    private function bumpSeverity(array &$stats, string $severity): void
    {
        if (isset($stats[$severity])) {
            $stats[$severity]++;
        }
    }
}
