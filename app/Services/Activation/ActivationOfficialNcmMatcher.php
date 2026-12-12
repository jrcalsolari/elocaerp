<?php

declare(strict_types=1);

namespace App\Services\Activation;

/**
 * Aponta o NCM vigente da tabela oficial quando o código do XML não existe mais.
 * A escolha usa a descrição do item dentro da mesma posição (6, 4 ou 2 dígitos).
 * Não devolve o primeiro código do prefixo.
 */
final class ActivationOfficialNcmMatcher
{
    /**
     * @param  list<string>  $descriptions
     * @param  list<array{code: string, description: string}>  $catalog
     * @return array{suggested_code: string, evidence: string}|null
     */
    public function suggest(string $emitted, array $descriptions, array $catalog): ?array
    {
        $emitted = preg_replace('/\D/', '', $emitted) ?? '';

        if (strlen($emitted) !== 8 || $catalog === []) {
            return null;
        }

        $subheading = substr($emitted, 0, 6);
        $sameSubheading = [];

        foreach ($catalog as $row) {
            $code = preg_replace('/\D/', '', (string) ($row['code'] ?? '')) ?? '';

            if (strlen($code) === 8 && $code !== $emitted && str_starts_with($code, $subheading)) {
                $sameSubheading[$code] = [
                    'code' => $code,
                    'description' => (string) ($row['description'] ?? ''),
                ];
            }
        }

        if (count($sameSubheading) === 1) {
            $only = array_values($sameSubheading)[0];

            return [
                'suggested_code' => $only['code'],
                'evidence' => 'NCM '.$emitted.' saiu da tabela. A subposição '.$subheading.' ficou com um único item vigente: '
                    .$only['code'].' — '.$only['description'].'.',
            ];
        }

        $queryTokens = $this->tokens(implode(' ', $descriptions));

        if ($queryTokens === []) {
            return null;
        }

        /** @var array<string, list<array{code: string, description: string}>> $byPrefix */
        $byPrefix = [];

        foreach ($catalog as $row) {
            $code = preg_replace('/\D/', '', (string) ($row['code'] ?? '')) ?? '';

            if (strlen($code) !== 8 || $code === $emitted) {
                continue;
            }

            $item = [
                'code' => $code,
                'description' => (string) ($row['description'] ?? ''),
            ];

            foreach ([6, 4, 2] as $length) {
                $byPrefix[substr($code, 0, $length)][] = $item;
            }
        }

        foreach ([6, 4, 2] as $length) {
            $candidates = $byPrefix[substr($emitted, 0, $length)] ?? [];
            $match = $this->best($queryTokens, $candidates, $length === 6 ? 0.18 : 0.32);

            if ($match !== null) {
                return [
                    'suggested_code' => $match['code'],
                    'evidence' => 'NCM '.$emitted.' não está na tabela vigente. Pela descrição do item, o código oficial na mesma posição é '
                        .$match['code'].' — '.$match['description'].'.',
                ];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $queryTokens
     * @param  list<array{code: string, description: string}>  $candidates
     * @return array{code: string, description: string}|null
     */
    private function best(array $queryTokens, array $candidates, float $minimum): ?array
    {
        $best = null;
        $bestScore = 0.0;
        $second = 0.0;

        foreach ($candidates as $candidate) {
            $score = $this->score($queryTokens, $this->tokens($candidate['description']));

            if ($score > $bestScore) {
                $second = $bestScore;
                $bestScore = $score;
                $best = $candidate;
            } elseif ($score > $second) {
                $second = $score;
            }
        }

        if ($best === null || $bestScore < $minimum) {
            return null;
        }

        if (count($candidates) > 1 && ($bestScore - $second) < 0.06) {
            return null;
        }

        return $best;
    }

    /**
     * @param  list<string>  $left
     * @param  list<string>  $right
     */
    private function score(array $left, array $right): float
    {
        if ($left === [] || $right === []) {
            return 0.0;
        }

        $shared = array_intersect($left, $right);
        $union = array_unique([...$left, ...$right]);
        $jaccard = count($shared) / count($union);
        $longShared = 0;

        foreach ($shared as $token) {
            if (mb_strlen($token) >= 5) {
                $longShared++;
            }
        }

        return $jaccard + min(0.4, $longShared * 0.12);
    }

    /**
     * @return list<string>
     */
    private function tokens(string $text): array
    {
        $text = mb_strtoupper($text);
        $text = strtr($text, [
            'Á' => 'A', 'À' => 'A', 'Ã' => 'A', 'Â' => 'A',
            'É' => 'E', 'Ê' => 'E',
            'Í' => 'I',
            'Ó' => 'O', 'Õ' => 'O', 'Ô' => 'O',
            'Ú' => 'U',
            'Ç' => 'C',
        ]);
        $parts = preg_split('/[^A-Z0-9]+/', $text) ?: [];
        $stop = [
            'DE', 'DA', 'DO', 'DAS', 'DOS', 'E', 'EM', 'COM', 'PARA', 'POR', 'OU', 'A', 'O', 'AS', 'OS',
            'NAO', 'SEM', 'MESMO', 'OUTRAS', 'OUTROS', 'OUTRA', 'OUTRO', 'TIPO', 'EXCETO',
        ];

        $tokens = [];

        foreach ($parts as $part) {
            if (strlen($part) < 3 || in_array($part, $stop, true)) {
                continue;
            }

            $tokens[$part] = $part;
        }

        return array_values($tokens);
    }
}
