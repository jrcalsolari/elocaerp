<?php

namespace App\Services\Field;

use App\Enums\FieldVisitStatus;
use App\Mail\FieldVisitEnRouteMail;
use App\Models\FieldPublicLink;
use App\Models\FieldVisit;
use App\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class FieldVisitCustomerNoticeService
{
    public function __construct(private readonly FieldPublicLinkService $links) {}

    /**
     * @return array{url: string, expires_at: string|null, service_order_number: string|null}
     */
    public function trackingLink(FieldVisit $visit): array
    {
        $visit->loadMissing('serviceOrder');
        $document = $visit->serviceOrder;
        if ($document === null) {
            throw ValidationException::withMessages([
                'field_visit' => ['Visita sem ordem de serviço vinculada.'],
            ]);
        }

        $existing = FieldPublicLink::query()
            ->where('linkable_type', $document->getMorphClass())
            ->where('linkable_id', $document->id)
            ->where('purpose', 'tracking')
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->latest()
            ->first();

        $link = $existing ?? $this->links->create($document, 'tracking', now()->addDays(30));

        return [
            'url' => $this->publicTrackingUrl($link->token),
            'expires_at' => $link->expires_at?->toIso8601String(),
            'service_order_number' => $document->number,
        ];
    }

    /**
     * @return array{sent: bool, email: string, tracking_url: string, message: string}
     */
    public function notifyDisplacement(FieldVisit $visit): array
    {
        $status = $visit->status instanceof FieldVisitStatus ? $visit->status->value : (string) $visit->status;
        if (! in_array($status, [FieldVisitStatus::EnRoute->value, FieldVisitStatus::InProgress->value], true)) {
            throw ValidationException::withMessages([
                'status' => ['Disponível apenas com visita em deslocamento ou em andamento.'],
            ]);
        }

        $visit->loadMissing([
            'address',
            'address.partner',
            'serviceOrder.customer.partner',
        ]);

        $email = $this->clientEmail($visit);
        if ($email === null) {
            throw ValidationException::withMessages([
                'email' => ['O cliente não tem e-mail cadastrado. Inclua o e-mail no parceiro antes de avisar.'],
            ]);
        }

        $tracking = $this->trackingLink($visit);
        $onSite = $status === FieldVisitStatus::InProgress->value;
        $order = $tracking['service_order_number'] ?: 'visita';
        $street = $visit->address?->street;
        $city = $visit->address?->city;
        $addressLabel = filled($street) || filled($city)
            ? trim(collect([$street, $city])->filter()->implode(', '))
            : null;

        try {
            Mail::to($email)->send(new FieldVisitEnRouteMail(
                customerName: (string) ($visit->address?->partner?->name ?? $visit->serviceOrder?->customer?->partner?->name ?? ''),
                serviceOrderNumber: $order,
                trackingUrl: $tracking['url'],
                onSite: $onSite,
                addressLabel: $addressLabel,
            ));
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'email' => ['Não foi possível enviar o e-mail agora. Tente de novo em instantes.'],
            ]);
        }

        $message = $onSite
            ? "E-mail enviado para {$email}. O cliente foi avisado de que o técnico já está no local."
            : "E-mail enviado para {$email}. O cliente acompanha o deslocamento em tempo real pelo link.";

        return [
            'sent' => true,
            'email' => $email,
            'tracking_url' => $tracking['url'],
            'message' => $message,
        ];
    }

    private function publicTrackingUrl(string $token): string
    {
        $path = route('field.public.show', $token, false);
        $tenant = tenant();
        $host = $tenant instanceof Tenant ? $tenant->primaryDomain() : null;

        if (is_string($host) && $host !== '') {
            $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'http';

            return $scheme.'://'.$host.$path;
        }

        return route('field.public.show', $token);
    }

    private function clientEmail(FieldVisit $visit): ?string
    {
        $candidates = [
            $visit->address?->partner?->email,
            $visit->serviceOrder?->customer?->partner?->email,
        ];

        foreach ($candidates as $email) {
            $email = is_string($email) ? trim($email) : '';
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $email;
            }
        }

        return null;
    }
}
