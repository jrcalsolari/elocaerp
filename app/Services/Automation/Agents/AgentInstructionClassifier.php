<?php

declare(strict_types=1);

namespace App\Services\Automation\Agents;

final class AgentInstructionClassifier
{
    /**
     * @return array{
     *     internet_access: bool,
     *     internet_reason: ?string,
     *     needs_connection: bool,
     *     connection_reason: ?string,
     * }
     */
    public function classify(string $instructions): array
    {
        $text = mb_strtolower($instructions);

        $internet = $this->detectInternet($text);
        $connection = $this->detectConnection($text);

        return [
            'internet_access' => $internet['needed'],
            'internet_reason' => $internet['reason'],
            'needs_connection' => $connection['needed'],
            'connection_reason' => $connection['reason'],
        ];
    }

    /**
     * @return array{needed: bool, reason: ?string}
     */
    private function detectInternet(string $text): array
    {
        $patterns = [
            'site' => 'Você pediu para consultar um site.',
            'internet' => 'Você mencionou pesquisa na internet.',
            'google' => 'Você pediu para buscar informações na web.',
            'página' => 'Você pediu para ler uma página externa.',
            'notícia' => 'Você pediu conteúdo de notícias na web.',
            'preço de mercado' => 'Você pediu preço de fora do cadastro.',
        ];

        foreach ($patterns as $needle => $reason) {
            if (str_contains($text, $needle)) {
                return ['needed' => true, 'reason' => $reason];
            }
        }

        return ['needed' => false, 'reason' => 'Dá para resolver com os dados do Gestão Hub.'];
    }

    /**
     * @return array{needed: bool, reason: ?string}
     */
    private function detectConnection(string $text): array
    {
        $patterns = [
            'api' => 'Você pediu consumo de API configurada.',
            'webhook' => 'Você pediu envio por webhook.',
            'sistema externo' => 'Você pediu enviar dados a um sistema externo.',
            'mande para' => 'Você pediu enviar dados para outro sistema.',
            'enviar para' => 'Você pediu enviar dados para outro sistema.',
        ];

        foreach ($patterns as $needle => $reason) {
            if (str_contains($text, $needle)) {
                return ['needed' => true, 'reason' => $reason];
            }
        }

        return ['needed' => false, 'reason' => null];
    }
}
