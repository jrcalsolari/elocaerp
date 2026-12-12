<?php

namespace App\Http\Controllers\Automation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Automation\StoreFlowRequest;
use App\Http\Requests\Automation\UpdateFlowRequest;
use App\Models\AgentAutomation;
use App\Services\Automation\AgentIntervalTickService;
use App\Services\Automation\FlowManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class AutomationFlowController extends Controller
{
    public function __construct(
        private readonly FlowManagementService $flows,
    ) {}

    public function store(StoreFlowRequest $request): RedirectResponse
    {
        $flow = $this->flows->create($request->validated(), $request->user()?->id);

        return redirect()
            ->route('automation.agents.index')
            ->with('success', 'Fluxo criado.')
            ->with('automation_agents_tab', 'flows')
            ->with('automation_flow_id', $flow->id);
    }

    public function update(UpdateFlowRequest $request, AgentAutomation $flow): RedirectResponse
    {
        $this->flows->update($flow, $request->validated());

        return back()
            ->with('success', 'Fluxo salvo.')
            ->with('automation_agents_tab', 'flows')
            ->with('automation_flow_id', $flow->id);
    }

    public function run(AgentAutomation $flow, AgentIntervalTickService $tick): RedirectResponse
    {
        $tick->runNow($flow);

        $success = config('automation.sync_manual_runs', true)
            ? 'Execução concluída. O agendamento não foi alterado.'
            : 'Execução iniciada. O agendamento não foi alterado.';

        return back()
            ->with('success', $success)
            ->with('automation_agents_tab', 'flows')
            ->with('automation_flow_id', $flow->id);
    }

    public function reset(AgentAutomation $flow): RedirectResponse
    {
        $this->flows->resetToDefault($flow);

        return back()
            ->with('success', 'Fluxo restaurado para o modelo padrão.')
            ->with('automation_agents_tab', 'flows')
            ->with('automation_flow_id', $flow->id);
    }

    public function destroy(AgentAutomation $flow): RedirectResponse
    {
        try {
            $this->flows->delete($flow);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return redirect()
            ->route('automation.agents.index')
            ->with('success', 'Fluxo excluído.')
            ->with('automation_agents_tab', 'flows');
    }
}
