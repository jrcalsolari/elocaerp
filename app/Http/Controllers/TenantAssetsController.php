<?php

namespace App\Http\Controllers;

use App\Support\Storage\UserFileStorage;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Controllers\TenantAssetsController as StanclTenantAssetsController;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantAssetsController extends StanclTenantAssetsController
{
    public function asset($path = null): StreamedResponse
    {
        if (! is_string($path) || $path === '' || $this->pathEscapesRoot($path)) {
            abort(404);
        }

        foreach (UserFileStorage::readDisks() as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->response($path);
            }
        }

        abort(404);
    }

    private function pathEscapesRoot(string $path): bool
    {
        return str_contains($path, '..')
            || str_contains($path, "\0")
            || str_starts_with($path, '/')
            || str_contains($path, '\\');
    }
}
