<?php

namespace App\Services\Fiscal;

use App\Models\FiscalDocument;
use Illuminate\Support\Facades\Http;

/**
 * Adapter SEFAZ — homologação real na Etapa 10; CI usa HTTP fake.
 */
class SefazAdapter
{
    public function authorize(FiscalDocument $document): FiscalDocument
    {
        if (config('fiscal.sefaz.fake', true)) {
            return $this->fakeAuthorize($document);
        }

        $endpoint = config('fiscal.sefaz.endpoint');
        $response = Http::timeout(30)
            ->withHeaders(['Content-Type' => 'application/xml'])
            ->post($endpoint.'/authorize', [
                'xml' => $document->xml_content,
            ]);

        if (! $response->successful()) {
            $document->update(['status' => 'rejected', 'metadata' => array_merge($document->metadata ?? [], [
                'sefaz_error' => $response->body(),
            ])]);

            return $document->fresh();
        }

        $data = $response->json();

        $document->update([
            'status' => 'authorized',
            'protocol' => $data['protocol'] ?? null,
            'access_key' => $data['access_key'] ?? $document->access_key,
            'authorized_at' => now(),
            'number' => $data['number'] ?? $document->number,
        ]);

        return $document->fresh();
    }

    public function fakeAuthorize(FiscalDocument $document): FiscalDocument
    {
        $accessKey = $this->generateAccessKey($document);

        $document->update([
            'status' => 'authorized',
            'number' => $document->number ?? 'HOM-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'access_key' => $accessKey,
            'protocol' => 'FAKE'.now()->format('YmdHis'),
            'authorized_at' => now(),
        ]);

        return $document->fresh();
    }

    private function generateAccessKey(FiscalDocument $document): string
    {
        $base = str_pad((string) random_int(0, 99999999999999), 43, '0', STR_PAD_LEFT);
        $dv = $this->mod11(substr($base, 0, 43));

        return substr($base, 0, 43).$dv;
    }

    private function mod11(string $key): string
    {
        $weights = [2, 3, 4, 5, 6, 7, 8, 9];
        $sum = 0;
        $weightIndex = 0;

        for ($i = strlen($key) - 1; $i >= 0; $i--) {
            $sum += (int) $key[$i] * $weights[$weightIndex % count($weights)];
            $weightIndex++;
        }

        $remainder = $sum % 11;
        $dv = 11 - $remainder;

        if ($dv >= 10) {
            return '0';
        }

        return (string) $dv;
    }
}
