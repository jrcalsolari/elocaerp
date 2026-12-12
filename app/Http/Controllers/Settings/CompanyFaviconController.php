<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Organization\CompanyFaviconService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompanyFaviconController extends Controller
{
    public function store(Request $request, CompanyFaviconService $companyFavicon): RedirectResponse
    {
        $validated = $request->validate([
            'company_favicon' => ['required', 'file', 'mimes:png,jpg,jpeg,webp,ico', 'max:1024'],
        ]);

        $companyFavicon->store($validated['company_favicon']);

        return back()->with('success', 'Favicon atualizado.');
    }

    public function destroy(CompanyFaviconService $companyFavicon): RedirectResponse
    {
        $companyFavicon->remove();

        return back()->with('success', 'Favicon removido.');
    }
}
