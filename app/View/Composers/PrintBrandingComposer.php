<?php

namespace App\View\Composers;

use App\Services\Organization\CompanyLogoService;
use App\Services\Organization\TenantSettingService;
use Illuminate\View\View;

final class PrintBrandingComposer
{
    public function __construct(
        private readonly CompanyLogoService $companyLogo,
        private readonly TenantSettingService $tenantSettings,
    ) {}

    public function compose(View $view): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $view->with([
            'companyLogoUrl' => $this->companyLogo->printSrc(),
            'companyName' => (string) $this->tenantSettings->get('company_name', config('app.name')),
        ]);
    }
}
