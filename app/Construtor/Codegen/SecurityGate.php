<?php

namespace App\Construtor\Codegen;

class SecurityGate
{
    public function __construct(
        private readonly GeneratedCodeValidator $codeValidator,
        private readonly GeneratedInsightQualityValidator $insightQualityValidator,
        private readonly ApiPathValidator $apiPathValidator,
        private readonly UrlAllowlistValidator $urlAllowlistValidator,
    ) {}

    /**
     * @param  array<string, string>  $files
     * @param  list<string>  $pendingExtSlugs
     * @return array{valid: bool, errors: list<string>}
     */
    public function validate(array $files, array $pendingExtSlugs = []): array
    {
        $errors = array_merge(
            $this->codeValidator->validate($files),
            $this->insightQualityValidator->validate($files),
            $this->apiPathValidator->validate($files, $pendingExtSlugs),
            $this->urlAllowlistValidator->validate($files),
        );

        return [
            'valid' => $errors === [],
            'errors' => $errors,
        ];
    }
}
