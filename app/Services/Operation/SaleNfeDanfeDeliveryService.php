<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Services\Fiscal\NfeDanfeService;
use App\Support\Http\LambdaPayload;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class SaleNfeDanfeDeliveryService
{
    public function __construct(
        private readonly SaleNfePreviewService $preview,
        private readonly NfeDanfeService $danfe,
        private readonly LambdaPayload $payload,
    ) {}

    public function danfeResponse(CommercialDocument $commercialDocument): Response
    {
        $this->assertSale($commercialDocument);

        $authorized = $this->preview->authorizedFiscalDocument($commercialDocument);

        if ($authorized) {
            if (blank($authorized->xml_content)) {
                return $this->previewFailure('O documento fiscal autorizado não possui XML.');
            }

            return $this->danfe->toResponse($authorized);
        }

        if (filled($commercialDocument->pdv_session_id)) {
            return $this->previewFailure('Venda do PDV sem NFC-e autorizada: a nota do balcão é a NFC-e, emitida no caixa.');
        }

        try {
            $xml = $this->preview->previewXml($commercialDocument);
        } catch (ValidationException $exception) {
            return $this->previewFailure($this->validationMessage($exception));
        } catch (InvalidArgumentException $exception) {
            return $this->previewFailure($exception->getMessage());
        }

        try {
            $pdf = $this->danfe->renderXml($xml);
        } catch (InvalidArgumentException $exception) {
            return $this->previewFailure($exception->getMessage());
        } catch (\Throwable $exception) {
            report($exception);

            return $this->previewFailure('Não foi possível gerar a pré-NF-e.');
        }

        $filename = 'pre-nfe-'.$this->fileSlug($commercialDocument).'.pdf';

        return $this->danfe->inlinePdf($pdf, $filename);
    }

    public function xmlResponse(CommercialDocument $commercialDocument): Response
    {
        $this->assertSale($commercialDocument);

        $authorized = $this->preview->authorizedFiscalDocument($commercialDocument);

        if ($authorized) {
            if (blank($authorized->xml_content)) {
                return $this->plainFailure('O documento fiscal autorizado não possui XML.');
            }

            return $this->danfe->xmlResponse($authorized);
        }

        // QA2-COM-077: venda do PDV não gera NF-e (a nota do balcão é a NFC-e, emitida no caixa).
        if (filled($commercialDocument->pdv_session_id)) {
            return $this->plainFailure('Venda do PDV sem NFC-e autorizada: não há XML para baixar.');
        }

        try {
            $xml = $this->preview->previewXml($commercialDocument);
        } catch (ValidationException $exception) {
            return $this->plainFailure($this->validationMessage($exception));
        } catch (InvalidArgumentException $exception) {
            return $this->plainFailure($exception->getMessage());
        }

        return $this->xmlDownload($xml, 'pre-nfe-'.$this->fileSlug($commercialDocument).'.xml');
    }

    private function assertSale(CommercialDocument $commercialDocument): void
    {
        if ($commercialDocument->type !== CommercialDocumentType::Sale) {
            abort(404);
        }
    }

    private function xmlDownload(string $xml, string $filename): Response
    {
        $safe = str_replace(['"', "\r", "\n"], '', $filename);

        return $this->payload->fromContents($xml, $safe, 'application/xml; charset=UTF-8');
    }

    /**
     * QA2-COM-046: o preview mostra a pendência formatada (422, HTML) e o modal desliga Imprimir/PDF.
     */
    private function previewFailure(string $message): Response
    {
        $messages = collect(preg_split('/(?<=\.)\s+(?=\p{Lu}|")/u', trim($message)) ?: [$message])
            ->map(fn (string $line) => trim($line))
            ->filter()
            ->values()
            ->all();

        return response()->view('fiscal.preview-unavailable', [
            'title' => 'Pré-NF-e indisponível',
            'messages' => $messages !== [] ? $messages : [$message],
        ], 422);
    }

    private function plainFailure(string $message): Response
    {
        return response($message, 422, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    private function validationMessage(ValidationException $exception): string
    {
        return collect($exception->errors())->flatten()->unique()->implode(' ')
            ?: 'Não foi possível gerar a NF-e.';
    }

    private function fileSlug(CommercialDocument $sale): string
    {
        $slug = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) ($sale->number ?: $sale->id)) ?: $sale->id;

        return trim($slug, '-') ?: (string) $sale->id;
    }

    public function canOfferDanfe(CommercialDocument $sale): bool
    {
        if ($sale->type !== CommercialDocumentType::Sale) {
            return false;
        }

        $status = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status
            : CommercialDocumentStatus::tryFrom((string) $sale->status);

        if ($status === CommercialDocumentStatus::Cancelled) {
            return false;
        }

        if ($this->preview->authorizedFiscalDocument($sale)) {
            return true;
        }

        if (filled($sale->pdv_session_id)) {
            return false;
        }

        $sale->loadMissing('items');

        return $sale->items->isNotEmpty();
    }
}
