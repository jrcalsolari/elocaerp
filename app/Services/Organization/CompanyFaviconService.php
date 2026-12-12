<?php

namespace App\Services\Organization;

use App\Support\Storage\UserFileStorage;
use Illuminate\Http\UploadedFile;

final class CompanyFaviconService
{
    public const SETTING_KEY = 'company.favicon_path';

    private const STORAGE_DIR = 'branding';

    private const FILE_BASENAME = 'favicon';

    /** @var list<string> */
    private const ALLOWED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'ico'];

    public function __construct(
        private readonly TenantSettingService $tenantSettings,
    ) {}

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
