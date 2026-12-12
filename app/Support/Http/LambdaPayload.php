<?php

declare(strict_types=1);

namespace App\Support\Http;

use App\Support\Storage\TemporaryObjectTransfer;
use Symfony\Component\HttpFoundation\Response;

/**
 * A resposta síncrona do Lambda não passa de 6 MB. Abaixo do limite o arquivo
 * volta no corpo; acima, vai para o bucket temporário e o JSON traz a URL.
 */
final class LambdaPayload
{
    public function __construct(
        private readonly TemporaryObjectTransfer $transfer,
    ) {}

    public static function limit(): int
    {
        return max(1, (int) config('filesystems.lambda_payload_limit', (int) (4.4 * 1024 * 1024)));
    }

    public function exceeds(int $bytes): bool
    {
        return $bytes > self::limit();
    }

    /**
     * Com $inline o arquivo abre no navegador (PDF na tela), inclusive pela URL do bucket.
     */
    public function fromContents(string $contents, string $filename, string $mime, bool $inline = false): Response
    {
        $disposition = $inline ? 'inline' : 'attachment';

        if (! $this->exceeds(strlen($contents))) {
            return response($contents, 200, [
                'Content-Type' => $mime,
                'Content-Disposition' => $disposition.'; filename="'.$this->quoted($filename).'"',
            ]);
        }

        return $this->respond($this->transfer->publishContents($contents, $filename, $mime, $disposition));
    }

    public function fromPath(string $path, string $filename, string $mime): Response
    {
        $bytes = filesize($path);

        if ($bytes === false || ! $this->exceeds($bytes)) {
            return response()->download($path, $filename, [
                'Content-Type' => $mime,
            ])->deleteFileAfterSend(true);
        }

        $stream = fopen($path, 'rb');

        if ($stream === false) {
            abort(500, 'Não foi possível ler o arquivo gerado.');
        }

        try {
            $payload = $this->transfer->publishStream($stream, $filename, $mime, $bytes);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }

            @unlink($path);
        }

        return $this->respond($payload);
    }

    public function fromExistingObject(string $disk, string $path, string $filename, string $mime, int $bytes): Response
    {
        return $this->respond($this->transfer->downloadPayload($disk, $path, $filename, $mime, $bytes));
    }

    /**
     * @param  array{url: string, filename: string, expires_at: string, bytes: int}  $payload
     */
    private function respond(array $payload): Response
    {
        if (request()->expectsJson()) {
            return response()->json($payload);
        }

        return redirect()->away($payload['url']);
    }

    private function quoted(string $filename): string
    {
        return str_replace(['"', "\r", "\n"], '', basename($filename));
    }
}
