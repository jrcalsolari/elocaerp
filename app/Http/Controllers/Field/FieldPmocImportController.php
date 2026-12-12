<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Concerns\RequiresFieldModule;
use App\Http\Controllers\Controller;
use App\Models\FieldRecurrence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldPmocImportController extends Controller
{
    use RequiresFieldModule;

    public function index(): Response
    {
        $this->authorize('field.recurrences.view');
        $this->requireFieldModule('activity_plans');

        return Inertia::render('Field/Pmoc/Import', []);
    }

    /**
     * CSV: name,partner_id,activity_type_id,interval_days,next_run_on
     */
    public function import(Request $request): RedirectResponse
    {
        $this->authorize('field.recurrences.create');
        $this->requireFieldModule('activity_plans');

        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt']]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = fgetcsv($handle);
        $count = 0;

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < 4) {
                continue;
            }

            FieldRecurrence::query()->create([
                'name' => $row[0],
                'partner_id' => $row[1] ?: null,
                'field_activity_type_id' => $row[2] ?: null,
                'rule' => ['interval_days' => (int) ($row[3] ?? 30)],
                'next_run_on' => $row[4] ?? now()->toDateString(),
            ]);
            $count++;
        }

        fclose($handle);

        $message = match (true) {
            $count === 0 => 'Nenhuma recorrência importada.',
            $count === 1 => '1 recorrência importada.',
            default => "{$count} recorrências importadas.",
        };

        return back()->with('success', $message);
    }
}
