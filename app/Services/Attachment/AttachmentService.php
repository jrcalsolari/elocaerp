<?php

namespace App\Services\Attachment;

use App\Models\Attachment;
use App\Support\Storage\TemporaryObjectTransfer;
use App\Support\Storage\UserFileStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AttachmentService
{
    /**
     * @param  list<UploadedFile>  $files
     * @return Collection<int, Attachment>
     */
    public function storeMany(Model $attachable, array $files, string $collection = 'default'): Collection
    {
        $directory = Str::of($attachable->getTable())->replace('_', '-').'/'.$attachable->getKey().'/'.$collection;
        $disk = UserFileStorage::name();

        return collect($files)->map(function (UploadedFile $file) use ($attachable, $collection, $directory, $disk) {
            $path = $file->store((string) $directory, $disk);

            return $attachable->attachments()->create([
                'disk' => $disk,
                'path' => $path,
                'filename' => $this->sanitizeFilename($file->getClientOriginalName()),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'collection' => $collection,
            ]);
        });
    }

    /**
     * @param  list<array{key: string, name: string, mime?: string|null}>  $uploads
     * @return Collection<int, Attachment>
     */
    public function storeTemporary(Model $attachable, array $uploads, string $collection, TemporaryObjectTransfer $transfer): Collection
    {
        $directory = Str::of($attachable->getTable())->replace('_', '-').'/'.$attachable->getKey().'/'.$collection;
        $disk = UserFileStorage::name();
        $maxBytes = $collection === 'photos' ? 5120 * 1024 : 10240 * 1024;

        return collect($uploads)->map(function (array $upload) use ($attachable, $collection, $directory, $disk, $maxBytes, $transfer) {
            $filename = $this->sanitizeFilename($upload['name']);
            $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

            if (! in_array($extension, $this->allowedExtensions($collection), true)) {
                abort(422, 'Tipo de arquivo não aceito.');
            }

            $size = $transfer->size($upload['key']);

            if ($size > $maxBytes) {
                $transfer->deleteIncoming($upload['key']);
                abort(422, 'O arquivo passa do tamanho permitido.');
            }

            $path = $directory.'/'.Str::uuid()->toString().'.'.$extension;
            $transfer->importToUploads($upload['key'], $path);

            return $attachable->attachments()->create([
                'disk' => $disk,
                'path' => $path,
                'filename' => $filename,
                'mime_type' => $this->acceptedMime($upload['mime'] ?? null, $extension),
                'size' => $size,
                'collection' => $collection,
            ]);
        });
    }

    public function downloadResponse(Attachment $attachment): Response
    {
        return Storage::disk($attachment->disk)->download(
            $attachment->path,
            $attachment->filename,
            ['Content-Type' => $attachment->mime_type ?? 'application/octet-stream'],
        );
    }

    public function rename(Attachment $attachment, string $filename): Attachment
    {
        $filename = $this->sanitizeFilename($filename);
        $originalExtension = pathinfo((string) $attachment->filename, PATHINFO_EXTENSION);
        $newExtension = pathinfo($filename, PATHINFO_EXTENSION);

        if ($originalExtension !== '' && $newExtension === '') {
            $filename .= '.'.$originalExtension;
        }

        $attachment->update([
            'filename' => $filename,
        ]);

        return $attachment->fresh();
    }

    public function destroy(Attachment $attachment): void
    {
        Storage::disk($attachment->disk)->delete($attachment->path);
        $attachment->delete();
    }

    public function sanitizeFilename(string $filename): string
    {
        $name = basename(str_replace(['\\', '/'], '', $filename));
        $name = trim($name);

        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'arquivo';
        }

        return Str::limit($name, 255, '');
    }

    /**
     * @return list<string>
     */
    private function allowedExtensions(string $collection): array
    {
        $images = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

        if ($collection === 'photos') {
            return $images;
        }

        return [...$images, 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt'];
    }

    private function acceptedMime(?string $mime, string $extension): string
    {
        $mime = strtolower(trim((string) $mime));

        if (preg_match('/^[\w.+-]+\/[\w.+-]+$/', $mime) === 1) {
            return $mime;
        }

        return match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf',
            'csv' => 'text/csv',
            'txt' => 'text/plain',
            default => 'application/octet-stream',
        };
    }
}
