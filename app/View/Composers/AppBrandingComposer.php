<?php

namespace App\View\Composers;

use App\Services\Organization\CompanyFaviconService;
use Illuminate\View\View;

final class AppBrandingComposer
{
    public function __construct(
        private readonly CompanyFaviconService $companyFavicon,
    ) {}

    public function compose(View $view): void
    {
        $fallback = '/images/branding/favicon.png';
        $appleTouch = '/images/branding/apple-touch-icon.png';
        $tenantFavicon = tenancy()->initialized ? $this->companyFavicon->url() : null;

        $view->with('tenantFaviconUrl', $tenantFavicon ?? $fallback);
        $view->with('tenantAppleTouchUrl', $tenantFavicon ?? $appleTouch);
    }
}
