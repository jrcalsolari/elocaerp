<?php

declare(strict_types=1);

namespace App\Support\Activation;

use App\Models\ActivationFile;

final class ActivationFileListPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function row(ActivationFile $file): array
    {
        $classification = $file->classification ?? [];

        if (isset($classification['commercial_class'])) {
            $classification['commercial_class_label'] = ActivationPresentation::commercialClassLabel(
                $classification['commercial_class'],
            );
        }

        return [
            'id' => $file->id,
            'state' => $file->state->value,
            'state_label' => $file->state->label(),
            'error_message' => $file->error_message,
            'identity_value' => $file->identity_value,
            'link_mode' => $file->link_mode?->value,
            'divergences' => $file->divergences ?? [],
            'classification' => $classification,
            'display' => ActivationPresentation::fileDisplay($file),
            'fiscal' => $file->fiscalDocument ? [
                'id' => $file->fiscalDocument->id,
                'number' => $file->fiscalDocument->number,
                'access_key' => $file->fiscalDocument->access_key,
                'total' => $file->fiscalDocument->total,
            ] : null,
        ];
    }
}
