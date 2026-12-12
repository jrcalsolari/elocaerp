<?php

namespace App\Http\Controllers\Field;

use App\Enums\FieldVisitStatus;
use App\Http\Controllers\Concerns\RequiresFieldModule;
use App\Http\Controllers\Controller;
use App\Models\CommercialDocument;
use App\Models\FieldGpsPoint;
use App\Models\FieldPublicLink;
use App\Models\Partner;
use App\Services\Field\FieldPublicLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldPublicController extends Controller
{
    use RequiresFieldModule;

    public function show(string $token, FieldPublicLinkService $links): Response|RedirectResponse
    {
        $link = $links->resolve($token);
        if ($link === null) {
            abort(404);
        }

        if ($link->purpose === 'service_request') {
            $this->requireFieldModule('service_request');

            return Inertia::render('Field/Public/ServiceRequest', [
                'token' => $token,
            ]);
        }

        if ($link->purpose === 'tracking' && $link->linkable_type === (new CommercialDocument)->getMorphClass()) {
            $document = $this->loadTrackingDocument($link);

            return Inertia::render('Field/Public/Tracking', array_merge(
                ['token' => $token],
                $this->buildTrackingPayload($document),
            ));
        }

        abort(404);
    }

    public function trackingStatus(string $token, FieldPublicLinkService $links): JsonResponse
    {
        $link = $links->resolve($token);
        if ($link === null || $link->purpose !== 'tracking' || $link->linkable_type !== (new CommercialDocument)->getMorphClass()) {
            abort(404);
        }

        $document = $this->loadTrackingDocument($link);

        return response()->json(array_merge(
            ['refreshed_at' => now()->toIso8601String()],
            $this->buildTrackingPayload($document),
        ));
    }

    public function submitServiceRequest(string $token, Request $request, FieldPublicLinkService $links): RedirectResponse
    {
        $link = $links->resolve($token);
        if ($link === null || $link->purpose !== 'service_request') {
            abort(404);
        }

        $this->requireFieldModule('service_request');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'description' => ['required', 'string', 'max:2000'],
        ]);

        Partner::query()->create([
            'type' => 'person',
            'legal_name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'is_lead' => true,
            'notes' => '[Solicitação Field] '.$data['description'],
        ]);

        return back()->with('success', 'Solicitação recebida. Entraremos em contato.');
    }

    private function loadTrackingDocument(FieldPublicLink $link): ?CommercialDocument
    {
        return CommercialDocument::query()->with([
            'fieldVisits' => fn ($q) => $q->orderBy('sequence')->with([
                'address',
                'responsibleTechnician.partner:id,name',
            ]),
        ])->find($link->linkable_id);
    }

    /**
     * @return array{headline: string, live: bool, technicianLocation: array<string, mixed>|null, technicianTrail: list<array{latitude: float, longitude: float}>, serviceOrder: array<string, mixed>|null}
     */
    private function buildTrackingPayload(?CommercialDocument $document): array
    {
        $visits = $document?->fieldVisits ?? collect();
        $enRouteVisit = $visits->first(fn ($v) => $v->status === FieldVisitStatus::EnRoute->value);
        $inProgressVisit = $visits->first(fn ($v) => $v->status === FieldVisitStatus::InProgress->value);

        $technicianLocation = null;
        $technicianTrail = [];
        $activeVisit = $enRouteVisit ?? $inProgressVisit;
        if ($activeVisit?->responsible_technician_id !== null && $enRouteVisit !== null) {
            $points = FieldGpsPoint::query()
                ->where('field_technician_id', $activeVisit->responsible_technician_id)
                ->where('recorded_at', '>=', now()->subHours(2))
                ->orderByDesc('recorded_at')
                ->limit(60)
                ->get(['latitude', 'longitude', 'recorded_at'])
                ->reverse()
                ->values();
            $technicianTrail = $points->map(fn (FieldGpsPoint $point) => [
                'latitude' => (float) $point->latitude,
                'longitude' => (float) $point->longitude,
            ])->all();
            $lastPoint = $points->last() ?? FieldGpsPoint::query()
                ->where('field_technician_id', $activeVisit->responsible_technician_id)
                ->orderByDesc('recorded_at')
                ->first();
            if ($lastPoint !== null) {
                $technicianLocation = [
                    'latitude' => (float) $lastPoint->latitude,
                    'longitude' => (float) $lastPoint->longitude,
                    'recorded_at' => $lastPoint->recorded_at?->toIso8601String(),
                    'technician_name' => $activeVisit->responsibleTechnician?->partner?->name,
                ];
            }
        }

        $headline = match (true) {
            $inProgressVisit !== null => 'O técnico já está no local do atendimento.',
            $enRouteVisit !== null => 'O técnico está a caminho.',
            $visits->isNotEmpty() && $visits->every(fn ($v) => FieldVisitStatus::from($v->status)->isTerminal()) => 'Todas as visitas desta ordem foram encerradas.',
            default => 'Aguardando deslocamento ou início do atendimento.',
        };

        return [
            'headline' => $headline,
            'live' => $enRouteVisit !== null,
            'technicianLocation' => $technicianLocation,
            'technicianTrail' => $technicianTrail,
            'serviceOrder' => $document ? [
                'number' => $document->number,
                'visits' => $visits->map(function ($v) {
                    $street = $v->address?->street;
                    $city = $v->address?->city;
                    $addressLabel = filled($street) || filled($city)
                        ? trim(collect([$street, $city])->filter()->implode(', '))
                        : null;

                    return [
                        'sequence' => $v->sequence,
                        'status' => $v->status,
                        'scheduled_at' => $v->scheduled_at?->toIso8601String(),
                        'address_label' => $addressLabel,
                        'latitude' => $v->address?->latitude,
                        'longitude' => $v->address?->longitude,
                        'technician_name' => $v->responsibleTechnician?->partner?->name,
                    ];
                })->values(),
            ] : null,
        ];
    }
}
