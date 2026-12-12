<?php

namespace App\Services\Fiscal;

use App\Models\FiscalDocumentEvent;
use Illuminate\Http\Response;
use InvalidArgumentException;
use NFePHP\DA\NFe\Daevento;

class NfeDaeventoService
{
    public function __construct(
        private readonly CertificateA1Service $certificateService,
        private readonly FiscalEventPrintXmlBuilder $printXmlBuilder,
    ) {}

    public function supports(FiscalDocumentEvent $event): bool
    {
        return $this->printXmlBuilder->canBuild($event);
    }

    public function render(FiscalDocumentEvent $event): string
    {
        $xml = $this->printXmlBuilder->resolve($event);

        if ($xml === null) {
            throw new InvalidArgumentException('Evento fiscal não possui XML autorizado para impressão.');
        }

        $document = $event->fiscalDocument;
        $branch = $document?->branch;

        if (! $branch) {
            throw new InvalidArgumentException('Filial emissora não encontrada.');
        }

        $daevento = new Daevento($xml, $this->certificateService->branchDaEventoEmitenteData($branch));
        $daevento->debugMode(false);

        return $daevento->render();
    }

    public function toResponse(FiscalDocumentEvent $event): Response
    {
        $pdf = $this->render($event);
        $document = $event->fiscalDocument;
        $sequence = (int) ($event->metadata['sequence_number'] ?? 0);
        $prefix = match ($event->event_type) {
            'cancelamento' => 'cancelamento-nfe',
            'cce' => 'cce-nfe',
            default => 'evento-nfe',
        };

        $filename = sprintf(
            '%s-%s-seq-%s.pdf',
            $prefix,
            $document?->number ?? $document?->id ?? 'evento',
            $sequence > 0 ? $sequence : $event->id,
        );

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$this->safeFilename($filename).'"',
        ]);
    }

    private function safeFilename(string $filename): string
    {
        return preg_replace('/[^a-zA-Z0-9._-]+/', '-', $filename) ?: 'evento.pdf';
    }
}
