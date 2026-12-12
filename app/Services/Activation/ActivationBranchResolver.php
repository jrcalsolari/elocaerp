<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\Branch;
use App\Support\Brazilian\BrazilianInputNormalizer;

final class ActivationBranchResolver
{
    public function matchBranchDocument(?string $document): ?Branch
    {
        $digits = BrazilianInputNormalizer::digitsOnly($document);

        if ($digits === null || $digits === '') {
            return null;
        }

        return Branch::query()->where('document_digits', $digits)->where('active', true)->first();
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return array{branch: Branch|null, role: string|null, error: string|null}
     */
    public function resolveForDocument(array $normalized): array
    {
        $issuer = $normalized['participants']['issuer'] ?? [];
        $recipient = $normalized['participants']['recipient'] ?? [];

        $issuerBranch = $this->matchBranchDocument($issuer['document'] ?? null);
        $recipientBranch = $this->matchBranchDocument($recipient['document'] ?? null);

        if ($issuerBranch === null && $recipientBranch === null) {
            return [
                'branch' => null,
                'role' => null,
                'error' => 'Nenhuma filial do tenant foi identificada como emitente ou destinatário.',
            ];
        }

        if ($issuerBranch !== null && $recipientBranch !== null && $issuerBranch->id !== $recipientBranch->id) {
            return [
                'branch' => $issuerBranch,
                'role' => 'issuer',
                'error' => null,
            ];
        }

        if ($recipientBranch !== null) {
            return ['branch' => $recipientBranch, 'role' => 'recipient', 'error' => null];
        }

        return ['branch' => $issuerBranch, 'role' => 'issuer', 'error' => null];
    }

    public function isOwnBranchDocument(?string $document): bool
    {
        return $this->matchBranchDocument($document) !== null;
    }

    /**
     * Papel da filial do tenant no XML quando ainda não há match no cadastro.
     *
     * @param  array<string, mixed>  $normalized
     */
    public function inferBranchRole(array $normalized): string
    {
        $resolution = $this->resolveForDocument($normalized);

        if ($resolution['role'] !== null) {
            return $resolution['role'];
        }

        $documentKind = (string) ($normalized['document']['document_kind'] ?? 'nfe');
        $model = (string) ($normalized['document']['model'] ?? '55');

        if ($documentKind === 'mdfe' || $model === '65') {
            return 'issuer';
        }

        if (in_array($documentKind, ['nfse', 'nfse_municipal', 'nfse_nacional'], true)) {
            $tpNf = (string) ($normalized['document']['tp_nf'] ?? '1');

            return $tpNf === '0' ? 'recipient' : 'issuer';
        }

        if ($documentKind === 'cte') {
            $tpCte = (string) ($normalized['document']['tp_cte'] ?? '0');

            return $tpCte === '0' ? 'issuer' : 'recipient';
        }

        $tpNf = (string) ($normalized['document']['tp_nf'] ?? '1');

        return $tpNf === '0' ? 'recipient' : 'issuer';
    }
}
