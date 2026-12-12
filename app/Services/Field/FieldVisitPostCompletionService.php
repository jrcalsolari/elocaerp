<?php

namespace App\Services\Field;

use App\Mail\FieldVisitCompletedMail;
use App\Models\FieldVisit;
use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldSatisfactionSettings;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class FieldVisitPostCompletionService
{
    public function __construct(
        private readonly FieldVisitTraveledKmService $km,
        private readonly FieldVisitRatingService $ratings,
        private readonly FieldPublicLinkService $publicLinks,
        private readonly TenantSettingService $tenantSettings,
    ) {}

    public function handle(FieldVisit $visit): void
    {
        $this->km->persistEstimate($visit);
        $visit->refresh()->load(['address.partner', 'serviceOrder']);

        $settings = FieldSatisfactionSettings::forTenant($this->tenantSettings);
        if (! ($settings['enabled'] ?? true)) {
            return;
        }

        $email = $this->clientEmail($visit);
        if ($email === null) {
            return;
        }

        $ratingUrl = null;
        if ($settings['auto_email_on_visit_completed'] ?? true) {
            $rating = $this->ratings->createLink($visit);
            $ratingUrl = URL::route('field.public.rating.show', ['token' => $rating->public_token]);
        }

        $trackingUrl = null;
        if ($settings['auto_email_visit_report'] ?? true) {
            $document = $visit->serviceOrder;
            if ($document !== null) {
                $link = $this->publicLinks->create($document, 'tracking', now()->addDays(30));
                $trackingUrl = route('field.public.show', $link->token);
            }
        }

        if ($ratingUrl === null && $trackingUrl === null) {
            return;
        }

        try {
            Mail::to($email)->queue(new FieldVisitCompletedMail($visit, $ratingUrl, $trackingUrl));
        } catch (\Throwable) {
            // SMTP tenant pode estar indisponível em dev
        }
    }

    private function clientEmail(FieldVisit $visit): ?string
    {
        $partner = $visit->address?->partner;
        if ($partner === null) {
            return null;
        }

        return $partner->email;
    }
}
