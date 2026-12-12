<?php

namespace App\Http\Controllers\Automation;

use App\Exceptions\DeletionBlockedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Automation\StoreAutomationFilterShortcutRequest;
use App\Http\Requests\Automation\UpdateAutomationFilterShortcutRequest;
use App\Models\AutomationFilterShortcut;
use App\Services\Automation\AutomationFilterShortcutService;
use Illuminate\Http\RedirectResponse;

class AutomationFilterShortcutController extends Controller
{
    public function __construct(
        private readonly AutomationFilterShortcutService $shortcuts,
    ) {}

    public function store(StoreAutomationFilterShortcutRequest $request): RedirectResponse
    {
        $this->shortcuts->create($request->validated(), $request->user()?->id);

        return redirect()
            ->route('automation.agents.index')
            ->with('success', 'Atalho salvo.')
            ->with('automation_agents_tab', 'shortcuts');
    }

    public function update(UpdateAutomationFilterShortcutRequest $request, AutomationFilterShortcut $shortcut): RedirectResponse
    {
        $this->shortcuts->update($shortcut, $request->validated());

        return back()->with('success', 'Atalho atualizado.');
    }

    public function destroy(AutomationFilterShortcut $shortcut): RedirectResponse
    {
        try {
            $this->shortcuts->delete($shortcut);
        } catch (DeletionBlockedException $exception) {
            return back()->withErrors(['delete' => $exception->getMessage()]);
        }

        return back()
            ->with('success', 'Atalho removido.')
            ->with('automation_agents_tab', 'shortcuts');
    }
}
