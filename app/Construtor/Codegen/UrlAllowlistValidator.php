<?php

namespace App\Construtor\Codegen;

class UrlAllowlistValidator
{
    /**
     * @param  array<string, string>  $files
     * @return list<string>
     */
    public function validate(array $files): array
    {
        $errors = [];
        $allowed = config('construtor.allowed_external_hosts', []);

        foreach ($files as $path => $content) {
            if (preg_match_all('/https?:\/\/[^\s\'"]+/', $content, $matches)) {
                foreach ($matches[0] as $url) {
                    if (str_contains($content, 'construtorOpenUrl')) {
                        continue;
                    }

                    $host = parse_url($url, PHP_URL_HOST);

                    if ($host === null || $host === false) {
                        continue;
                    }

                    if (! in_array($host, $allowed, true)) {
                        $errors[] = "URL externa não permitida ({$host}) em {$path}. Use construtorOpenUrl().";
                    }
                }
            }
        }

        return $errors;
    }
}
