<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFileState;
use App\Models\ActivationFile;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Support\Brazilian\BrazilianInputNormalizer;

final class ActivationFiscalPartnerLinkService
{
    public function linkPartner(Partner $partner): void
    {
        $digits = $partner->document_digits;

        if ($digits === null || $digits === '') {
            return;
        }

        $files = ActivationFile::query()
            ->where('state', ActivationFileState::Effected)
            ->whereNotNull('fiscal_document_id')
            ->whereNotNull('normalized')
            ->get();

        foreach ($files as $file) {
            if (! $this->fileInvolvesDocument($file->normalized ?? [], $digits)) {
                continue;
            }

            FiscalDocument::query()
                ->whereKey($file->fiscal_document_id)
                ->whereNull('partner_id')
                ->update(['partner_id' => $partner->id]);
        }
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    private function fileInvolvesDocument(array $normalized, string $digits): bool
    {
        foreach (['issuer', 'recipient', 'carrier'] as $role) {
            $participant = $normalized['participants'][$role] ?? null;

            if (! is_array($participant)) {
                continue;
            }

            $participantDigits = BrazilianInputNormalizer::digitsOnly($participant['document'] ?? null);

            if ($participantDigits === $digits) {
                return true;
            }
        }

        return false;
    }
}
