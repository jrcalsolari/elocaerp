<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\CommercialDocument;
use App\Models\FiscalDocument;

final class ActivationReturnReferenceResolver
{
    /**
     * @param  array<string, mixed>  $normalized
     * @return array{fiscal: ?FiscalDocument, commercial: ?CommercialDocument, referenced_keys: list<string>}
     */
    public function resolve(array $normalized): array
    {
        $keys = $normalized['references']['referenced_access_keys'] ?? [];

        if (! is_array($keys)) {
            $keys = [];
        }

        foreach ($keys as $key) {
            $digits = preg_replace('/\D/', '', (string) $key) ?? '';

            if (strlen($digits) !== 44) {
                continue;
            }

            $fiscal = FiscalDocument::query()->where('access_key', $digits)->first();

            if ($fiscal !== null) {
                $commercial = $fiscal->commercial_document_id
                    ? CommercialDocument::query()->find($fiscal->commercial_document_id)
                    : CommercialDocument::query()
                        ->where('metadata->access_key', $digits)
                        ->first();

                return [
                    'fiscal' => $fiscal,
                    'commercial' => $commercial,
                    'referenced_keys' => $keys,
                ];
            }
        }

        return [
            'fiscal' => null,
            'commercial' => null,
            'referenced_keys' => $keys,
        ];
    }
}
