<?php

namespace App\Services\ProductLabels;

use App\Support\Storage\UserFileStorage;
use Illuminate\Support\Str;

class ProductLabelImageLoader
{
    private const MAX_BYTES = 5_242_880;

    /**
     * Carrega bytes de imagem apenas de paths relativos ao disco public do tenant.
     */
    public function load(?string $url): string
    {
        if ($url === null || $url === '') {
            return '';
        }

        if (Str::startsWith($url, 'data:')) {
            return $this->loadDataUri($url);
        }

        $relative = $this->resolvePublicRelativePath($url);

        if ($relative === null) {
            return '';
        }

        $bytes = UserFileStorage::get($relative);

        if (! is_string($bytes) || strlen($bytes) > self::MAX_BYTES) {
            return '';
        }

        return $bytes;
    }

    private function loadDataUri(string $url): string
    {
        if (! preg_match('#^data:image/(jpeg|jpg|png|gif|webp);base64,#i', $url)) {
            return '';
        }

        $payload = substr($url, (int) strpos($url, ',') + 1);
        $bytes = base64_decode($payload, true);

        if ($bytes === false || strlen($bytes) > self::MAX_BYTES) {
            return '';
        }

        return $bytes;
    }

    private function resolvePublicRelativePath(string $url): ?string
    {
        foreach (['/tenancy/assets/', '/storage/'] as $prefix) {
            if (Str::startsWith($url, $prefix)) {
                return ltrim(substr($url, strlen($prefix)), '/');
            }
        }

        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path)) {
            return null;
        }

        foreach (['/tenancy/assets/', '/storage/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return ltrim(substr($path, strlen($prefix)), '/');
            }
        }

        return null;
    }
}
