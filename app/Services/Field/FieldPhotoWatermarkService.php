<?php

namespace App\Services\Field;

use App\Models\FieldVisit;
use App\Models\User;
use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldMobilePolicy;

class FieldPhotoWatermarkService
{
    public function __construct(
        private readonly TenantSettingService $tenantSettings,
        private readonly FieldTechnicianResolver $technicians,
    ) {}

    /**
     * Aplica marca d'água textual em JPEG/PNG (data URL) quando a política mobile exige.
     */
    public function applyToDataUrl(FieldVisit $visit, string $dataUrl, ?User $user = null): string
    {
        $technician = $user !== null ? $this->technicians->forUser($user) : null;
        $policy = FieldMobilePolicy::forTechnician($this->tenantSettings, $technician);
        $wm = $policy['photo_watermark'] ?? [];
        if (! is_array($wm) || ! ($wm['address'] ?? false) && ! ($wm['coordinates'] ?? false) && ! ($wm['order_identifier'] ?? false)) {
            return $dataUrl;
        }

        if (! str_starts_with($dataUrl, 'data:image/') || ! extension_loaded('gd')) {
            return $dataUrl;
        }

        [$meta, $encoded] = explode(',', $dataUrl, 2);
        $binary = base64_decode($encoded, true);
        if ($binary === false) {
            return $dataUrl;
        }

        $image = @imagecreatefromstring($binary);
        if ($image === false) {
            return $dataUrl;
        }

        $visit->loadMissing(['address', 'serviceOrder:id,number']);
        $lines = [];
        if ($wm['order_identifier'] ?? false) {
            $lines[] = 'OS '.($visit->serviceOrder?->number ?? $visit->id);
        }
        if ($wm['address'] ?? false) {
            $addr = $visit->address;
            $lines[] = trim(collect([$addr?->street, $addr?->number, $addr?->city])->filter()->implode(', ')) ?: 'Endereço';
        }
        if ($wm['coordinates'] ?? false) {
            $lat = $visit->latitude ?? $visit->address?->latitude;
            $lng = $visit->longitude ?? $visit->address?->longitude;
            if ($lat !== null && $lng !== null) {
                $lines[] = sprintf('%.5f, %.5f', (float) $lat, (float) $lng);
            }
        }

        $text = implode(' | ', $lines);
        if ($text === '') {
            imagedestroy($image);

            return $dataUrl;
        }

        $white = imagecolorallocate($image, 255, 255, 255);
        $shadow = imagecolorallocate($image, 0, 0, 0);
        $y = imagesy($image) - 12;
        imagestring($image, 3, 11, $y - 1, $text, $shadow);
        imagestring($image, 3, 10, $y - 2, $text, $white);

        ob_start();
        imagejpeg($image, null, 88);
        imagedestroy($image);
        $out = ob_get_clean();

        return 'data:image/jpeg;base64,'.base64_encode($out ?: $binary);
    }
}
