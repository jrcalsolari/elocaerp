<?php

declare(strict_types=1);

namespace App\Support\Activation;

use App\Enums\ActivationFileState;
use App\Enums\ActivationFiscalLinkMode;
use App\Models\ActivationFile;

final class ActivationPresentation
{
    public static function commercialTypeLabel(?string $type): ?string
    {
        if ($type === null || $type === '') {
            return null;
        }

        return match ($type) {
            'sale' => 'Venda',
            'purchase' => 'Compra',
            'sale_return' => 'Devolução de venda',
            default => $type,
        };
    }

    public static function commercialClassLabel(?string $class): ?string
    {
        if ($class === null || $class === '') {
            return null;
        }

        return match ($class) {
            'sale_candidate' => 'Possível venda',
            'purchase_candidate' => 'Possível compra',
            'retail_candidate' => 'Varejo (NFC-e)',
            'remessa' => 'Remessa',
            'devolucao' => 'Devolução',
            default => str_replace('_', ' ', $class),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function fileDisplay(ActivationFile $file): array
    {
        if ($file->state === ActivationFileState::Skipped) {
            $classification = $file->classification ?? [];
            $kindLabel = $classification['detected_kind_label']
                ?? ActivationXmlDocumentClassifier::kindLabel((string) ($classification['detected_kind'] ?? 'unknown'));

            return [
                'title' => $file->original_name,
                'subtitle' => $kindLabel,
                'commercial_class_label' => null,
                'link_mode_label' => null,
            ];
        }

        $normalized = $file->normalized ?? [];
        $document = $normalized['document'] ?? [];
        $issuer = $normalized['participants']['issuer'] ?? [];
        $recipient = $normalized['participants']['recipient'] ?? [];
        $totals = $normalized['totals'] ?? [];

        $number = trim((string) ($document['number'] ?? ''));
        if ($number === '' && $file->fiscalDocument?->number) {
            $number = trim((string) $file->fiscalDocument->number);
        }

        $model = (string) ($document['model'] ?? $file->detected_model ?? '55');
        $modelLabel = $model === '65' ? 'NFC-e' : 'NF-e';

        $title = $number !== ''
            ? sprintf('%s nº %s', $modelLabel, $number)
            : ($file->identity_value ? 'Chave '.$file->identity_value : $file->original_name);

        $totalLabel = null;
        if (isset($totals['total'])) {
            $totalLabel = 'R$ '.$totals['total'];
        } elseif ($file->fiscalDocument?->total !== null && $file->fiscalDocument->total !== '') {
            $totalLabel = 'R$ '.$file->fiscalDocument->total;
        }

        return [
            'title' => $title,
            'subtitle' => trim(implode(' · ', array_filter([
                $document['issue_date'] ?? null,
                trim((string) ($recipient['name'] ?? '')) ?: trim((string) ($issuer['name'] ?? '')),
                $totalLabel,
            ]))) ?: null,
            'commercial_class_label' => self::commercialClassLabel($file->classification['commercial_class'] ?? null),
            'link_mode_label' => $file->link_mode instanceof ActivationFiscalLinkMode ? $file->link_mode->label() : null,
        ];
    }
}
