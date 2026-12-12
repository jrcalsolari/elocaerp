<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Organization\CompanyLogoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompanyLogoController extends Controller
{
    public function store(Request $request, CompanyLogoService $companyLogo): RedirectResponse
    {
        $validated = $request->validate([
            'company_logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp,gif', 'max:2048'],
        ]);

        $companyLogo->store($validated['company_logo']);

        return back()->with('success', 'Logotipo atualizado.');
    }

    public function destroy(CompanyLogoService $companyLogo): RedirectResponse
    {
        $companyLogo->remove();

        return back()->with('success', 'Logotipo removido.');
    }
}
