<?php

namespace App\Services\Organization;

use App\Support\Storage\UserFileStorage;
use Illuminate\Http\UploadedFile;

final class CompanyLogoService
{
    public const SETTING_KEY = 'company.logo_path';

    private const STORAGE_DIR = 'branding';

    private const FILE_BASENAME = 'logo';

    /** @var list<string> */
    private const ALLOWED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'gif'];

    public function __construct(
        private readonly TenantSettingService $tenantSettings,
    ) {}

    /**
     * URL pública absoluta (configurações, links externos).
     */
    public function url(): ?string
    {
        $path = $this->storedPath();

        if ($path === null) {
            return null;
        }

        if (tenancy()->initialized) {
            return url('/tenancy/assets/'.$path);
        }

        return UserFileStorage::disk()->url($path);
    }

    /**
     * Src para impressão: data URI embutido (não depende de fetch HTTP separado).
     */
    public function printSrc(): ?string
    {
        return $this->inlineDataUri() ?? $this->url();
    }

    public function inlineDataUri(): ?string
    {
        $path = $this->storedPath();

        if ($path === null) {
            return null;
        }

        $bytes = UserFileStorage::get($path);

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        [$bytes, $mime] = $this->normalizeImageBytes($path, $bytes);

        if ($bytes === null || $mime === null) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    public function storedPath(): ?string
    {
        $path = $this->tenantSettings->get(self::SETTING_KEY);

        if (! is_string($path) || $path === '') {
            return null;
        }

        return $path;
    }

    public function store(UploadedFile $file): string
    {
        $this->deleteStoredFiles();

        $extension = $this->normalizeExtension($file);
        $relativePath = self::STORAGE_DIR.'/'.self::FILE_BASENAME.'.'.$extension;

        UserFileStorage::disk()->putFileAs(
            self::STORAGE_DIR,
            $file,
            self::FILE_BASENAME.'.'.$extension,
        );

        $this->tenantSettings->set(self::SETTING_KEY, $relativePath);

        return $this->url() ?? '';
    }

    public function remove(): void
    {
        $this->deleteStoredFiles();
        $this->tenantSettings->set(self::SETTING_KEY, null);
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function normalizeImageBytes(string $path, string $bytes): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => null,
        };

        if ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $image = @imagecreatefromwebp($bytes);

            if ($image !== false) {
                ob_start();
                imagepng($image);
                $converted = ob_get_clean() ?: null;
                imagedestroy($image);

                if (is_string($converted) && $converted !== '') {
                    return [$converted, 'image/png'];
                }
            }
        }

        if ($mime === null) {
            $info = @getimagesizefromstring($bytes);
            $mime = is_array($info) ? ($info['mime'] ?? null) : null;
        }

        if ($mime === null) {
            return [null, null];
        }

        return [$bytes, $mime];
    }

    private function normalizeExtension(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            return 'png';
        }

        return $extension === 'jpeg' ? 'jpg' : $extension;
    }

    private function deleteStoredFiles(): void
    {
        $current = $this->storedPath();

        if ($current !== null) {
            UserFileStorage::delete($current);
        }

        foreach (self::ALLOWED_EXTENSIONS as $extension) {
            $candidate = self::STORAGE_DIR.'/'.self::FILE_BASENAME.'.'.$extension;

            if ($candidate !== $current) {
                UserFileStorage::delete($candidate);
            }
        }
    }
}
