<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Support\Activation\DecimalScale;
use App\Support\Brazilian\BrazilianDocumentValidator;
use App\Support\Brazilian\BrazilianInputNormalizer;

final class ActivationStructuralValidator
{
    public function __construct(
        private readonly ActivationBranchResolver $branches,
    ) {}

    /**
     * @param  array<string, mixed>  $normalized
     * @return list<string>
     */
    public function validate(array $normalized): array
    {
        $documentKind = (string) ($normalized['document']['document_kind'] ?? 'nfe');

        return match ($documentKind) {
            'nfse', 'nfse_municipal', 'nfse_nacional' => $this->validateNfse($normalized),
            'cte' => $this->validateCte($normalized),
            'mdfe' => $this->validateMdfe($normalized),
            default => $this->validateNfe($normalized),
        };
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return list<string>
     */
    private function validateNfe(array $normalized): array
    {
        $errors = [];

        $accessKey = (string) ($normalized['document']['access_key'] ?? '');
        $model = (string) ($normalized['document']['model'] ?? '');

        if (strlen($accessKey) !== 44) {
            $errors[] = 'Chave de acesso inválida.';
        }

        if (! in_array($model, ['55', '65'], true)) {
            $errors[] = 'Modelo fiscal não suportado nesta entrega.';
        }

        if (($normalized['items'] ?? []) === []) {
            $errors[] = 'A nota não possui itens.';
        }

        foreach (['issuer', 'recipient'] as $role) {
            $participant = $normalized['participants'][$role] ?? [];
            $digits = BrazilianInputNormalizer::digitsOnly($participant['document'] ?? null);

            if ($digits === null || $digits === '') {
                if ($role === 'recipient' && $model === '65') {
                    continue;
                }

                $errors[] = "Documento ausente para {$role}.";

                continue;
            }

            if (! BrazilianDocumentValidator::isValid($digits)) {
                $errors[] = "Documento inválido para {$role}.";
            }
        }

        $errors = array_merge($errors, $this->validateBranchCandidate($normalized));

        $items = is_array($normalized['items'] ?? null) ? $normalized['items'] : [];
        $itemTotalSum = DecimalScale::sum(array_column($items, 'total'), 2);
        $subtotal = (string) ($normalized['totals']['subtotal'] ?? '0');

        if (! DecimalScale::sameMoneyWithinTolerance($itemTotalSum, $subtotal, $this->productSubtotalTolerance(count($items)))) {
            $errors[] = 'Subtotal dos itens diverge do total de produtos da nota.';
        }

        return $errors;
    }

    /**
     * vProd da nota é a soma arredondada das linhas. Cada item pode divergir um centavo.
     * O teto de R$ 1 evita aceitar uma nota com total realmente errado.
     */
    private function productSubtotalTolerance(int $itemCount): string
    {
        $extra = bcmul((string) max(0, $itemCount - 1), '0.01', 2);
        $tolerance = bcadd('0.02', $extra, 2);

        return bccomp($tolerance, '1.00', 2) > 0 ? '1.00' : $tolerance;
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return list<string>
     */
    private function validateNfse(array $normalized): array
    {
        $errors = [];

        if ((string) ($normalized['document']['number'] ?? '') === '') {
            $errors[] = 'Número da NFS-e ausente.';
        }

        if (($normalized['items'] ?? []) === []) {
            $errors[] = 'A NFS-e não possui serviço identificado.';
        }

        return array_merge($errors, $this->validateBranchCandidate($normalized));
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return list<string>
     */
    private function validateCte(array $normalized): array
    {
        $errors = [];

        if (strlen((string) ($normalized['document']['access_key'] ?? '')) !== 44) {
            $errors[] = 'Chave de acesso do CT-e inválida.';
        }

        if (($normalized['items'] ?? []) === []) {
            $errors[] = 'CT-e sem valor de prestação identificado.';
        }

        $errors = array_merge($errors, $this->validateBranchCandidate($normalized));

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return list<string>
     */
    private function validateMdfe(array $normalized): array
    {
        $errors = [];

        if (strlen((string) ($normalized['document']['access_key'] ?? '')) !== 44) {
            $errors[] = 'Chave de acesso do MDF-e inválida.';
        }

        return array_merge($errors, $this->validateBranchCandidate($normalized));
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return list<string>
     */
    private function validateBranchCandidate(array $normalized): array
    {
        $errors = [];

        if (config('activation.defer_erp_commit', true)) {
            $role = $this->branches->inferBranchRole($normalized);
            $participant = $normalized['participants'][$role === 'recipient' ? 'recipient' : 'issuer'] ?? [];
            $digits = BrazilianInputNormalizer::digitsOnly($participant['document'] ?? null);

            if ($digits === null || $digits === '') {
                $errors[] = 'Não foi possível identificar o CNPJ da filial neste XML.';
            }
        } else {
            $branchResolution = $this->branches->resolveForDocument($normalized);

            if ($branchResolution['error'] !== null) {
                $errors[] = $branchResolution['error'];
            }
        }

        return $errors;
    }
}
