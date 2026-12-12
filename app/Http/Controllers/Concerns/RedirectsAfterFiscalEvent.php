<?php

namespace App\Http\Controllers\Concerns;

use App\Models\FiscalDocumentEvent;
use App\Services\Fiscal\FiscalEventResponseParser;
use App\Services\Fiscal\NfeDaeventoService;
use Illuminate\Http\RedirectResponse;

trait RedirectsAfterFiscalEvent
{
    protected function redirectAfterCce(FiscalDocumentEvent $event): RedirectResponse
    {
        if ($event->event_type !== 'cce') {
            return back()->with('success', 'Evento fiscal registrado.');
        }

        if ($event->status === 'authorized') {
            $sequence = (int) ($event->metadata['sequence_number'] ?? 0);
            $suffix = $sequence > 0 ? " (sequência {$sequence})" : '';

            return $this->redirectWithAuthorizedEventPrint(
                $event,
                back()->with('success', "Carta de correção autorizada pela SEFAZ{$suffix}."),
            );
        }

        if ($event->status === 'rejected') {
            $code = (string) ($event->metadata['cStat'] ?? '');
            $reason = (string) ($event->metadata['xMotivo'] ?? 'A SEFAZ recusou a carta de correção.');
            $message = trim($code !== '' ? "{$code} — {$reason}" : $reason);

            return back()->with('error', "Carta de correção recusada. {$message}");
        }

        return back()->with('success', 'Carta de correção enviada; aguardando retorno da SEFAZ.');
    }

    protected function redirectAfterCancellation(FiscalDocumentEvent $event): RedirectResponse
    {
        if ($event->event_type !== 'cancelamento') {
            return back()->with('success', 'Evento fiscal registrado.');
        }

        if ($event->status === 'authorized') {
            return $this->redirectWithAuthorizedEventPrint(
                $event,
                back()->with('success', 'NF-e cancelada na SEFAZ. O pedido de venda foi reaberto para novo faturamento.'),
            );
        }

        if ($event->status === 'rejected') {
            $code = (string) ($event->metadata['cStat'] ?? '');
            $reason = (string) ($event->metadata['xMotivo'] ?? 'A SEFAZ recusou o cancelamento.');
            $message = trim($code !== '' ? "{$code} — {$reason}" : $reason);

            return back()->with('error', "Cancelamento recusado. {$message}");
        }

        return back()->with('success', 'Cancelamento enviado; aguardando retorno da SEFAZ.');
    }

    protected function redirectWithAuthorizedEventPrint(
        FiscalDocumentEvent $event,
        RedirectResponse $redirect,
    ): RedirectResponse {
        if ($event->status !== 'authorized') {
            return $redirect;
        }

        $event = $event->fresh(['fiscalDocument']);
        app(FiscalEventResponseParser::class)->repairFromStoredXml($event);
        $event->refresh()->loadMissing('fiscalDocument');

        if (! app(NfeDaeventoService::class)->supports($event)) {
            return $redirect;
        }

        $number = $event->fiscalDocument?->number;
        $title = match ($event->event_type) {
            'cancelamento' => $number ? "Cancelamento — NF {$number}" : 'Cancelamento — comprovante',
            'cce' => $number ? "CC-e — NF {$number}" : 'CC-e — comprovante',
            default => 'Comprovante do evento fiscal',
        };

        return $redirect->with('fiscal_event_print', [
            'fiscalDocument' => $event->fiscal_document_id,
            'event' => $event->id,
            'title' => $title,
        ]);
    }
}
