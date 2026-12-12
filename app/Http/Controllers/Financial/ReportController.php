<?php

namespace App\Http\Controllers\Financial;

use App\Http\Controllers\Controller;
use App\Services\Financial\DreService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('platform.report-hub.index', ['hub' => 'financeiro']);
    }

    public function dre(Request $request, DreService $dre): Response
    {
        $month = (string) $request->input('month', now()->format('Y-m'));
        $compare = (string) $request->input('compare', 'previous_month');

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = now()->format('Y-m');
        }

        if (! in_array($compare, ['previous_month', 'previous_year'], true)) {
            $compare = 'previous_month';
        }

        return Inertia::render('Financial/Dre/Index', [
            'dashboard' => $dre->dashboard($month, $compare),
        ]);
    }
}
