<?php

use App\Ai\Runtime\UnfulfilledAnnouncementGuard;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\Usage;

function announcementResponse(string $text): AgentResponse
{
    return new AgentResponse('inv-1', $text, new Usage, new Meta);
}

test('detecta turno que só anuncia a consulta sem chamar ferramenta', function (string $text) {
    expect((new UnfulfilledAnnouncementGuard)->isUnfulfilled(announcementResponse($text)))->toBeTrue();
})->with([
    'Para descobrir qual fornecedor tem mais compras, preciso verificar os dados. Vou consultar as métricas consolidadas para identificar isso. Um momento, por favor.',
    'Vou buscar os títulos vencidos e já te trago o resultado.',
    'Aguarde enquanto levanto os números.',
]);

test('não trata como anúncio resposta com dados, pergunta ao usuário, ferramenta chamada ou aprovação pendente', function () {
    $guard = new UnfulfilledAnnouncementGuard;

    $withTool = announcementResponse('Vou consultar as métricas. Um momento.')
        ->withToolCallsAndResults(collect([new ToolCall('call-1', 'GetPartnerInsightsTool', [])]), collect());

    $pending = announcementResponse('Vou verificar o cadastro. Um momento.')
        ->withPendingApprovals(collect([new PendingApproval('call-2', 'UpdatePartnerTool', [])]));

    expect($guard->isUnfulfilled(announcementResponse('O fornecedor com mais compras é Máquinas Pesadas SP, com R$ 627,00.')))->toBeFalse()
        ->and($guard->isUnfulfilled(announcementResponse('Qual período você quer que eu considere para consultar?')))->toBeFalse()
        ->and($guard->isUnfulfilled($withTool))->toBeFalse()
        ->and($guard->isUnfulfilled($pending))->toBeFalse();
});
