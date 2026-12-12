<?php

namespace App\Support\Storage;

use App\Support\Http\LambdaPayload;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

final class UserFileStorage
{
    public static function name(): string
    {
        return (string) config('filesystems.uploads_disk', 's3');
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(self::name());
    }

    /**
     * Disco de gravação primeiro; local e public cobrem arquivos já gravados antes do S3.
     *
     * @return list<string>
     */
    public static function readDisks(): array
    {
        return array_values(array_unique([
            self::name(),
            'local',
            'public',
        ]));
    }

    public static function put(string $path, string $contents): void
    {
        self::disk()->put($path, $contents);
    }

    public static function exists(string $path): bool
    {
        foreach (self::readDisks() as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return true;
            }
        }

        return false;
    }

    public static function get(string $path): ?string
    {
        foreach (self::readDisks() as $disk) {
            if (! Storage::disk($disk)->exists($path)) {
                continue;
            }

            $contents = Storage::disk($disk)->get($path);

            return is_string($contents) ? $contents : null;
        }

        return null;
    }

    public static function delete(string $path): void
    {
        foreach (self::readDisks() as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        }
    }

    public static function download(string $path, string $name): Response
    {
        foreach (self::readDisks() as $diskName) {
            $disk = Storage::disk($diskName);

            if (! $disk->exists($path)) {
                continue;
            }

            $size = (int) $disk->size($path);
            $driver = (string) config("filesystems.disks.{$diskName}.driver");

            if ($driver === 's3' && app(LambdaPayload::class)->exceeds($size)) {
                $mime = $disk->mimeType($path) ?: 'application/octet-stream';

                return app(LambdaPayload::class)->fromExistingObject($diskName, $path, $name, $mime, $size);
            }

            return $disk->download($path, $name);
        }

        abort(404);
    }
}
