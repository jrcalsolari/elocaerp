<?php

namespace App\Ai\Contracts;

use App\Ai\Support\AiAssistantContext;

/**
 * Agente de tela que oferece sugestões de pedidos prontos ("Experimente pedir") no painel do copiloto.
 */
interface ProvidesScreenSuggestions
{
    /**
     * Sugestões curtas, em linguagem natural, exibidas como atalhos no copiloto da tela.
     *
     * @return list<string>
     */
    public function suggestions(AiAssistantContext $context): array;
}
