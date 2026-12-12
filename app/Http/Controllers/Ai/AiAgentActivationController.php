<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Models\AgentAutomation;
use App\Services\Automation\FlowManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Ativar agora" do cartão de agente criado pelo copiloto: liga ou desliga o fluxo pela própria conversa,
 * com a mesma permissão de ligar e desligar da Central.
 */
class AiAgentActivationController extends Controller
{
    public function __invoke(Request $request, AgentAutomation $flow, FlowManagementService $flows): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = (bool) $data['enabled'];

        abort_unless($user->can('automation.flows.toggle'), 403, 'Sem permissão para ligar e desligar fluxos na Central.');

        if ($enabled && $flow->agent !== null && ! $flow->agent->enabled) {
            abort_unless($user->can('automation.agents.update'), 403, 'Sem permissão para ligar o agente deste fluxo.');
        }

        $flow = $flows->setActive($flow, $enabled);

        return response()->json([
            'flow_id' => (string) $flow->id,
            'enabled' => (bool) $flow->enabled,
            'agent_enabled' => (bool) $flow->agent?->enabled,
        ]);
    }
}
