<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\SiteContactRequest;
use App\Mail\SiteContactMail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

/**
 * Site institucional no domínio central. Em subdomínio de empresa (tenancy
 * inicializada) a raiz mantém o comportamento de aplicação: login ou cockpit.
 */
class SiteController extends Controller
{
    public function home(Request $request): View|RedirectResponse
    {
        if (tenancy()->initialized) {
            return $this->redirectToApplication();
        }

        return view('site.home', [
            'tenantDomainSuffix' => (string) config('tenancy.tenant_domain_suffix', 'localhost'),
            'segments' => config('site.segments', []),
            'whatsapp' => config('site.whatsapp'),
        ]);
    }

    public function privacy(): View
    {
        return view('site.privacy', [
            'tenantDomainSuffix' => (string) config('tenancy.tenant_domain_suffix', 'localhost'),
            'privacyEmail' => config('site.privacy_email'),
        ]);
    }

    public function contact(SiteContactRequest $request): RedirectResponse
    {
        $recipient = config('site.contact_email');

        if (filled($recipient)) {
            Mail::to($recipient)->send(new SiteContactMail($request->safe()->except('website')));
        }

        return redirect()->to(route('home').'#contato')->with('site_contact_sent', true);
    }

    private function redirectToApplication(): RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        if (! Auth::user()->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        return redirect()->route('dashboard');
    }
}
