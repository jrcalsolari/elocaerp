<?php

declare(strict_types=1);

namespace App\Support\Storage;

use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Upload direto para o bucket temporário e cópia server-side para o disco oficial.
 * O corpo do arquivo não passa pelo Lambda.
 */
final class TemporaryObjectTransfer
{
    public function diskName(): string
    {
        return (string) config('filesystems.temporary_disk', 's3_temporary');
    }

    /**
     * @return array{key: string, url: string, headers: array<string, string>, expires_at: string}
     */
    public function presignUpload(string $filename, string $contentType): array
    {
        $key = $this->incomingKey($filename);
        $expires = now()->addMinutes($this->minutes());
        $contentType = $this->contentType($contentType);

        $signed = $this->signingDisk($this->diskName())->temporaryUploadUrl($key, $expires, [
            'ContentType' => $contentType,
        ]);

        return [
            'key' => $key,
            'url' => $signed['url'],
            'headers' => $this->clientHeaders($signed['headers'] ?? [], $contentType),
            'expires_at' => $expires->toIso8601String(),
        ];
    }

    public function size(string $key): int
    {
        $this->assertIncomingKey($key);
        $disk = $this->serverDisk();

        if (! $disk->exists($key)) {
            abort(422, 'O arquivo temporário não está mais disponível. Envie novamente.');
        }

        return (int) $disk->size($key);
    }

    /**
     * @return array{sha256: string, bytes: int}
     */
    public function checksum(string $key): array
    {
        $this->assertIncomingKey($key);
        $stream = $this->serverDisk()->readStream($key);

        if (! is_resource($stream)) {
            abort(422, 'O arquivo temporário não está mais disponível. Envie novamente.');
        }

        $hash = hash_init('sha256');
        $bytes = 0;

        try {
            while (! feof($stream)) {
                $chunk = fread($stream, 1024 * 1024);

                if ($chunk === false || $chunk === '') {
                    break;
                }

                $bytes += strlen($chunk);
                hash_update($hash, $chunk);
            }
        } finally {
            fclose($stream);
        }

        return [
            'sha256' => hash_final($hash),
            'bytes' => $bytes,
        ];
    }

    public function importToUploads(string $key, string $destination): void
    {
        $this->assertIncomingKey($key);
        $source = $this->serverDisk();

        if (! $source->exists($key)) {
            abort(422, 'O arquivo temporário não está mais disponível. Envie novamente.');
        }

        $destinationDisk = UserFileStorage::name();
        $destinationAdapter = Storage::disk($destinationDisk);

        if ($source instanceof AwsS3V3Adapter && $destinationAdapter instanceof AwsS3V3Adapter) {
            $this->copyObject($source, $key, $destinationAdapter, $destination);
        } else {
            $stream = $source->readStream($key);

            if (! is_resource($stream)) {
                abort(422, 'O arquivo temporário não está mais disponível. Envie novamente.');
            }

            try {
                $destinationAdapter->writeStream($destination, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }

        $source->delete($key);
    }

    public function deleteIncoming(string $key): void
    {
        $this->assertIncomingKey($key);
        $this->serverDisk()->delete($key);
    }

    /**
     * @param  resource  $stream
     * @return array{url: string, filename: string, expires_at: string, bytes: int}
     */
    public function publishStream($stream, string $filename, string $mime, int $bytes): array
    {
        $key = $this->outgoingKey($filename);
        $this->serverDisk()->writeStream($key, $stream);

        return $this->downloadPayload($this->diskName(), $key, $filename, $mime, $bytes);
    }

    /**
     * @return array{url: string, filename: string, expires_at: string, bytes: int}
     */
    public function publishContents(string $contents, string $filename, string $mime, string $disposition = 'attachment'): array
    {
        $key = $this->outgoingKey($filename);
        $this->serverDisk()->put($key, $contents);

        return $this->downloadPayload($this->diskName(), $key, $filename, $mime, strlen($contents), $disposition);
    }

    /**
     * @param  'attachment'|'inline'  $disposition
     * @return array{url: string, filename: string, expires_at: string, bytes: int}
     */
    public function downloadPayload(
        string $disk,
        string $path,
        string $filename,
        string $mime,
        int $bytes,
        string $disposition = 'attachment',
    ): array {
        $expires = now()->addMinutes($this->minutes());
        $url = $this->signingDisk($disk)->temporaryUrl($path, $expires, [
            'ResponseContentType' => $mime,
            'ResponseContentDisposition' => ($disposition === 'inline' ? 'inline' : 'attachment')
                .'; filename="'.$this->dispositionName($filename).'"',
        ]);

        return [
            'url' => $url,
            'filename' => $this->dispositionName($filename),
            'expires_at' => $expires->toIso8601String(),
            'bytes' => $bytes,
        ];
    }

    public function assertIncomingKey(string $key): void
    {
        $tenantId = $this->tenantId();
        $prefix = $tenantId.'/incoming/';

        if (! str_starts_with($key, $prefix) || $this->keyIsUnsafe($key)) {
            abort(422, 'Arquivo temporário inválido.');
        }
    }

    private function copyObject(
        AwsS3V3Adapter $source,
        string $sourceKey,
        AwsS3V3Adapter $destination,
        string $destinationPath,
    ): void {
        $sourceBucket = (string) $source->getConfig()['bucket'];
        $destinationBucket = (string) $destination->getConfig()['bucket'];
        $root = trim((string) ($destination->getConfig()['root'] ?? ''), '/');
        $destinationKey = $root === ''
            ? ltrim($destinationPath, '/')
            : $root.'/'.ltrim($destinationPath, '/');

        $source->getClient()->copyObject([
            'Bucket' => $destinationBucket,
            'Key' => $destinationKey,
            'CopySource' => $sourceBucket.'/'.$sourceKey,
        ]);
    }

    private function serverDisk(): AwsS3V3Adapter
    {
        $disk = Storage::disk($this->diskName());

        if (! $disk instanceof AwsS3V3Adapter) {
            throw new RuntimeException('O bucket temporário precisa do driver s3.');
        }

        return $disk;
    }

    private function signingDisk(string $diskName): AwsS3V3Adapter
    {
        $config = config("filesystems.disks.{$diskName}");

        if (! is_array($config) || ($config['driver'] ?? null) !== 's3') {
            throw new RuntimeException('O disco '.$diskName.' não gera URL temporária.');
        }

        $public = config('filesystems.temporary_url');

        if (is_string($public) && $public !== '') {
            $config['endpoint'] = $public;
        }

        unset($config['temporary_url']);

        $disk = Storage::build($config);

        if (! $disk instanceof AwsS3V3Adapter) {
            throw new RuntimeException('O disco '.$diskName.' não gera URL temporária.');
        }

        return $disk;
    }

    private function incomingKey(string $filename): string
    {
        return $this->tenantId().'/incoming/'.Str::uuid()->toString().'/'.$this->safeFilename($filename);
    }

    private function outgoingKey(string $filename): string
    {
        return $this->tenantId().'/outgoing/'.Str::uuid()->toString().'/'.$this->safeFilename($filename);
    }

    private function tenantId(): string
    {
        $tenantId = tenant('id');

        if (! is_string($tenantId) || $tenantId === '' || $this->keyIsUnsafe($tenantId)) {
            abort(422, 'Tenant não inicializado para o armazenamento.');
        }

        return $tenantId;
    }

    private function safeFilename(string $filename): string
    {
        $name = basename(str_replace('\\', '/', $filename));
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?? '';
        $name = trim($name, '.-');

        if ($name === '') {
            $name = 'arquivo';
        }

        return Str::limit($name, 80, '');
    }

    private function dispositionName(string $filename): string
    {
        return str_replace(['"', "\r", "\n"], '', $this->safeFilename($filename));
    }

    private function contentType(string $contentType): string
    {
        $contentType = trim($contentType);

        if ($contentType === '' || ! preg_match('/^[\w.+-]+\/[\w.+-]+$/', $contentType)) {
            return 'application/octet-stream';
        }

        return $contentType;
    }

    /**
     * @param  array<string, array<int, string>|string>  $headers
     * @return array<string, string>
     */
    private function clientHeaders(array $headers, string $contentType): array
    {
        $kept = [];

        foreach ($headers as $name => $value) {
            $lower = strtolower((string) $name);

            if (in_array($lower, ['host', 'content-length', 'transfer-encoding', 'authorization'], true)) {
                continue;
            }

            $kept[(string) $name] = is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
        }

        $kept['Content-Type'] = $contentType;

        return $kept;
    }

    private function keyIsUnsafe(string $key): bool
    {
        return str_contains($key, '..')
            || str_contains($key, '\\')
            || str_contains($key, "\0")
            || str_starts_with($key, '/');
    }

    private function minutes(): int
    {
        return max(1, (int) config('filesystems.temporary_url_minutes', 15));
    }
}
