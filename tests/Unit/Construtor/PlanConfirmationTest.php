<?php

use App\Construtor\Chat\PlanCopy;
use App\Construtor\Chat\PlanPrompt;

it('rewrites plan assistant copy to ask for confirmation', function () {
    $message = PlanPrompt::assistantMessage(
        'Pronto. Atualizei a tela conforme solicitado.',
        "## O que você vai ver\n- Números de a pagar e a receber\n- Gráficos comparando as contas",
    );

    expect($message)
        ->not->toContain('Atualizei')
        ->toContain('Números de a pagar')
        ->toContain('Posso montar essa tela agora');
});

it('strips routes and api jargon from the user-facing plan', function () {
    $message = PlanPrompt::assistantMessage(
        'Vou montar o financeiro.',
        "## Endpoints Utilizados\n- GET `/api/v1/financial-titles`\n- requestApi para buscar dados\n\n## O que entra na tela\n- Indicadores de a pagar e a receber\n- Gráficos e uma tabela das contas",
    );

    expect($message)
        ->not->toContain('/api/v1/')
        ->not->toContain('requestApi')
        ->not->toContain('GET /')
        ->not->toContain('Endpoints')
        ->toContain('Indicadores de a pagar')
        ->toContain('Posso montar essa tela agora');
});

it('preserves markdown bold markers in the user-facing plan', function () {
    $message = PlanPrompt::assistantMessage(
        'Montei um plano para a tela.',
        "## O que poderá fazer\n- **Gerenciar Colunas**: Crie e remova colunas.\n- **Mover Cards**: Mova contas entre colunas.",
    );

    expect($message)
        ->toContain('**Gerenciar Colunas**')
        ->toContain('**Mover Cards**');
});

it('strips kanban component names from user-facing plan', function () {
    $message = PlanPrompt::assistantMessage(
        'Montei o plano.',
        "## Integração com API\n- KanbanBoard para colunas\n\n## O que você vai ver\n- Um quadro visual das contas a receber\n- Colunas que você cria e renomeia",
    );

    expect($message)
        ->toContain('quadro visual')
        ->not->toContain('KanbanBoard')
        ->not->toContain('Integração')
        ->toContain('Posso montar essa tela agora');
});

it('sanitizes technical jargon even when the plan lives only in the message body', function () {
    $presented = PlanCopy::presentAssistant(
        "Pronto. Atualizei a tela.\n\n## Endpoints Utilizados\n- GET `/api/v1/financial-titles`\n\n## O que entra na tela\n- Números de a pagar e a receber\n- Pie Charts\n\n## Layout\n- Grid para métrica (2x2)\n\n## Estado e Interações\n- Utilização de requestApi",
        ['mode' => 'patch', 'applied' => true],
    );

    expect($presented['content'])
        ->toContain('Números de a pagar')
        ->toContain('Gráficos de pizza')
        ->not->toContain('/api/v1/')
        ->not->toContain('requestApi')
        ->not->toContain('Endpoints')
        ->not->toContain('2x2')
        ->not->toContain('Pie Charts');
});
