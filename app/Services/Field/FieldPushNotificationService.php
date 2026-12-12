<?php

namespace App\Services\Field;

use App\Enums\FieldVisitStatus;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\UserNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FieldPushNotificationService
{
    public function notifyVisitUpdated(FieldVisit $visit): void
    {
        $visit->loadMissing('responsibleTechnician');
        $technician = $visit->responsibleTechnician;

        if ($technician === null) {
            return;
        }

        $status = FieldVisitStatus::tryFrom((string) $visit->status);

        $this->notifyTechnician(
            $technician,
            'Visita atualizada',
            'Situação: '.($status?->label() ?? (string) $visit->status),
            [
                'type' => 'field.visit.updated',
                'visit_id' => $visit->id,
                'commercial_document_id' => $visit->commercial_document_id,
                'status' => (string) $visit->status,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function notifyTechnician(FieldTechnician $technician, string $title, string $body, array $data = []): void
    {
        $this->storeInAppNotification($technician, $title, $body, $data);

        $token = $technician->device_push_token;
        if ($token === null || trim($token) === '') {
            return;
        }

        if ($this->isExpoPushToken($token)) {
            $this->sendExpoPush($token, $title, $body, $data);

            return;
        }

        $this->sendFcmLegacy($token, $title, $body, $data, $technician->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storeInAppNotification(FieldTechnician $technician, string $title, string $body, array $data): void
    {
        if ($technician->tenant_member_id === null) {
            return;
        }

        $visitId = $data['visit_id'] ?? null;
        $url = is_string($visitId) && $visitId !== ''
            ? 'locerp-field://visit/'.$visitId
            : null;

        UserNotification::query()->create([
            'tenant_member_id' => $technician->tenant_member_id,
            'event_key' => is_string($data['type'] ?? null) ? $data['type'] : 'field.mobile',
            'title' => $title,
            'body' => $body,
            'url' => $url,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function sendExpoPush(string $token, string $title, string $body, array $data): void
    {
        $headers = ['Content-Type' => 'application/json'];
        $accessToken = config('services.expo.access_token');
        if (is_string($accessToken) && $accessToken !== '') {
            $headers['Authorization'] = 'Bearer '.$accessToken;
        }

        $response = Http::timeout(8)
            ->withHeaders($headers)
            ->post(config('services.expo.push_url'), [
                'to' => $token,
                'title' => $title,
                'body' => $body,
                'data' => $data,
                'sound' => 'default',
                'priority' => 'high',
            ]);

        if (! $response->successful()) {
            Log::warning('field.expo_push.failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function sendFcmLegacy(string $token, string $title, string $body, array $data, string $technicianId): void
    {
        $serverKey = config('services.fcm.server_key');
        if (! is_string($serverKey) || $serverKey === '') {
            return;
        }

        $response = Http::timeout(8)
            ->withHeaders([
                'Authorization' => 'key='.$serverKey,
                'Content-Type' => 'application/json',
            ])
            ->post('https://fcm.googleapis.com/fcm/send', [
                'to' => $token,
                'notification' => [
                    'title' => $title,
                    'body' => $body,
                ],
                'data' => array_map(
                    fn ($value) => is_scalar($value) ? (string) $value : json_encode($value),
                    $data,
                ),
                'priority' => 'high',
            ]);

        if (! $response->successful()) {
            Log::warning('field.fcm.failed', [
                'technician_id' => $technicianId,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        }
    }

    private function isExpoPushToken(string $token): bool
    {
        return str_starts_with($token, 'ExponentPushToken[')
            || str_starts_with($token, 'ExpoPushToken[');
    }
}
