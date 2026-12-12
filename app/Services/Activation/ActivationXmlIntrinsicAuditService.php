<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\Ncm;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Auditoria somente do XML normalizado — não depende de cadastro nem do TaxEngine.
 */
final class ActivationXmlIntrinsicAuditService
{
    private const MONEY_TOLERANCE = 0.02;

    /**
     * @param  array<string, mixed>  $normalized
     * @return list<array<string, mixed>>
     */
    public function auditNormalized(array $normalized, string $activationFileId): array
    {
        $findings = [];
        $document = $normalized['document'] ?? [];

        $issueDate = $document['issue_date'] ?? null;

        if (is_string($issueDate) && $issueDate !== '') {
            try {
                if (now()->startOfDay()->lt(Carbon::parse($issueDate)->startOfDay())) {
                    $findings[] = $this->finding(
                        $activationFileId,
                        null,
                        'issue_date_future',
                        'medium',
                        'Data de emissão no futuro',
                        'A data de emissão é posterior à data atual.',
                    );
                }
            } catch (\Throwable) {
                $findings[] = $this->finding(
                    $activationFileId,
                    null,
                    'issue_date_invalid',
                    'low',
                    'Data de emissão inválida',
                    'Não foi possível interpretar a data de emissão do documento.',
                );
            }
        }

        $tpNf = (string) ($document['tp_nf'] ?? '');
        $items = $normalized['items'] ?? [];
        $itemsTotal = 0.0;

        foreach ($items as $item) {
            $itemNumber = (int) ($item['item_number'] ?? 0);
            $itemsTotal += (float) ($item['total'] ?? 0);

            $ncm = Ncm::normalizeCode((string) ($item['ncm'] ?? ''));

            if ($ncm === null || $ncm === '' || strlen($ncm) !== 8) {
                $findings[] = $this->finding(
                    $activationFileId,
                    $itemNumber,
                    'ncm_format',
                    'medium',
                    'NCM inválido no item',
                    'O NCM deve conter 8 dígitos para conferência com a tabela vigente.',
                    ['ncm' => $item['ncm'] ?? null],
                );
            } elseif (! Ncm::query()->where('code', $ncm)->exists()) {
                $findings[] = $this->finding(
                    $activationFileId,
                    $itemNumber,
                    'ncm_unknown',
                    'low',
                    'NCM não encontrado na tabela',
                    'O NCM não consta na tabela central — revise classificação fiscal do item.',
                    ['ncm' => $ncm],
                );
            }

            $cfop = preg_replace('/\D/', '', (string) ($item['cfop'] ?? '')) ?? '';

            if ($cfop !== '' && $tpNf !== '') {
                $first = $cfop[0] ?? '';
                $expected = $tpNf === '0' ? ['1', '2', '3'] : ['5', '6', '7'];

                if (! in_array($first, $expected, true)) {
                    $findings[] = $this->finding(
                        $activationFileId,
                        $itemNumber,
                        'cfop_tp_nf',
                        'medium',
                        'CFOP incoerente com tipo da nota',
                        sprintf(
                            'CFOP %s parece incompatível com tpNF=%s (entrada x saída).',
                            $cfop,
                            $tpNf,
                        ),
                        ['cfop' => $cfop, 'tp_nf' => $tpNf],
                    );
                }
            }

            if (! isset($item['cst_icms']) && ! $this->itemHasIcmsTax($item)) {
                $findings[] = $this->finding(
                    $activationFileId,
                    $itemNumber,
                    'icms_missing',
                    'low',
                    'ICMS não informado no item',
                    'Item sem CST/CSOSN ou grupo ICMS — dificulta validação tributária.',
                );
            }
        }

        $headerTotal = (float) ($normalized['totals']['total'] ?? 0);

        if ($headerTotal > 0 && $itemsTotal > 0 && abs($headerTotal - $itemsTotal) > self::MONEY_TOLERANCE * max(1, count($items))) {
            $findings[] = $this->finding(
                $activationFileId,
                null,
                'total_mismatch',
                'medium',
                'Total da nota x soma dos itens',
                sprintf(
                    'Total informado R$ %.2f diverge da soma dos itens R$ %.2f.',
                    $headerTotal,
                    $itemsTotal,
                ),
            );
        }

        return $findings;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function itemHasIcmsTax(array $item): bool
    {
        foreach ($item['taxes'] ?? [] as $tax) {
            if (strtoupper((string) ($tax['tax_code'] ?? '')) === 'ICMS') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>
     */
    private function finding(
        string $activationFileId,
        ?int $itemNumber,
        string $code,
        string $severity,
        string $title,
        string $message,
        ?array $context = null,
    ): array {
        return [
            'id' => (string) Str::uuid(),
            'code' => $code,
            'severity' => $severity,
            'title' => $title,
            'message' => $message,
            'activation_file_id' => $activationFileId,
            'item_number' => $itemNumber,
            'phase' => 'xml_intrinsic',
            'context' => $context,
        ];
    }
}
