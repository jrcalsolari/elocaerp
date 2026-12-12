<?php

namespace App\Http\Controllers\Automation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Automation\StoreAutomationConnectionRequest;
use App\Models\AutomationConnection;
use App\Services\Automation\AutomationConnectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AutomationConnectionController extends Controller
{
    public function __construct(
        private readonly AutomationConnectionService $connections,
    ) {}

    public function store(StoreAutomationConnectionRequest $request): RedirectResponse
    {
        $this->connections->store($request->validated(), $request->user()?->id);

        return redirect()
            ->route('automation.agents.index')
            ->with('success', 'Conexão criada.')
            ->with('automation_agents_tab', 'connections');
    }

    public function toggle(Request $request, AutomationConnection $connection): RedirectResponse
    {
        $connection->update(['enabled' => $request->boolean('enabled')]);

        return back()->with('success', 'Conexão atualizada.');
    }
}
