<?php

declare(strict_types=1);

namespace App\Services\Activation;

final class ActivationClassifierService
{
    /**
     * @param  array<string, mixed>  $normalized
     * @return array<string, mixed>
     */
    public function classify(array $normalized, string $branchRole): array
    {
        $cfops = array_values(array_unique(array_filter(array_map(
            fn (array $item): string => (string) ($item['cfop'] ?? ''),
            $normalized['items'] ?? [],
        ))));

        $finNfe = (string) ($normalized['document']['fin_nfe'] ?? '1');
        $pendencies = [];
        $commercialClass = null;
        $hints = [];

        $remessaCfops = ['5908', '5909', '6908', '6909', '5949', '6949'];

        foreach ($cfops as $cfop) {
            if (in_array($cfop, $remessaCfops, true)) {
                $commercialClass = 'remessa';
                $hints[] = 'Operação de remessa ou transferência';

                break;
            }
        }

        $model = (string) ($normalized['document']['model'] ?? '55');

        if ($commercialClass === null) {
            if ($model === '65') {
                $commercialClass = 'retail_candidate';
                $hints[] = 'NFC-e de varejo — não gera baixa de PDV nesta importação';
            } elseif ($branchRole === 'recipient') {
                $commercialClass = 'purchase_candidate';
            } elseif ($branchRole === 'issuer') {
                $commercialClass = 'sale_candidate';
            } else {
                $pendencies[] = 'classificacao_comercial';
            }
        }

        if ($finNfe === '4') {
            $commercialClass = 'devolucao';
            $hints[] = 'Devolução indicada pela finalidade da NF-e';
        }

        if ($commercialClass === null) {
            $pendencies[] = 'classificacao_comercial';
        }

        return [
            'commercial_class' => $commercialClass,
            'pendencies' => $pendencies,
            'cfops' => $cfops,
            'hints' => $hints,
            'creates_commercial_document' => in_array($commercialClass, ['purchase_candidate', 'sale_candidate', 'retail_candidate', 'devolucao'], true),
        ];
    }
}
