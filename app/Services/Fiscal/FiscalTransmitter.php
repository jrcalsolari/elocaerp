<?php

namespace App\Services\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Events\Realtime\FiscalDocumentUpdated;
use App\Jobs\Fiscal\ConsultNfeReceiptJob;
use App\Jobs\Fiscal\TransmitFiscalDocumentJob;
use App\Models\FiscalDocument;
use App\Services\Notifications\DomainNotificationDispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use NFePHP\Common\Exception\ValidatorException;
use NFePHP\Common\Soap\SoapFake;
use NFePHP\NFe\Common\Standardize;
use NFePHP\NFe\Complements;
use NFePHP\NFe\Tools;

class FiscalTransmitter
{
    public function __construct(
        private readonly NfeMakeAdapter $nfeMakeAdapter,
        private readonly NfseDpsAdapter $nfseDpsAdapter,
        private readonly CertificateA1Service $certificateService,
        private readonly FiscalNumberingService $numberingService,
        private readonly SefazConsumptionGuard $consumptionGuard,
    ) {}

    public function dispatch(FiscalDocument $document): FiscalDocument
    {
        TransmitFiscalDocumentJob::dispatch(
            tenant('id'),
            $document->id,
        );

        return $document->fresh();
    }

    public function transmitNow(FiscalDocument $document, bool $fromQueue = false): FiscalDocument
    {
        return match ($document->type) {
            FiscalDocumentType::Nfe, FiscalDocumentType::Nfce => $this->transmitNfe($document, $fromQueue),
            FiscalDocumentType::Nfse => $this->transmitNfse($document),
            default => throw new InvalidArgumentException('Tipo de documento não transmissível.'),
        };
    }

    public function consumoIndevidoMessage(FiscalDocument $document): ?string
    {
        if ($this->shouldFake()) {
            return null;
        }

        $this->absorbOpenConsumoIndevido($document);
        $document->loadMissing('branch');

        return $this->consumptionGuard->cooldownMessage((string) ($document->branch?->document_digits ?? ''));
    }

    public function consultReceipt(FiscalDocument $document): FiscalDocument
    {
        if (blank($document->receipt)) {
            throw new InvalidArgumentException('Documento sem recibo para consulta.');
        }

        $cooldown = $this->consumoIndevidoMessage($document);
        if ($cooldown !== null) {
            throw ValidationException::withMessages(['fiscal' => $cooldown]);
        }

        $branch = $document->branch;
        $tools = $this->makeTools($branch, $document->type);
        $response = $tools->sefazConsultaRecibo($document->receipt);

        return $this->handleNfeAuthorizationResponse($document, $document->xml_content ?? '', $response);
    }

    private function transmitNfe(FiscalDocument $document, bool $fromQueue = false): FiscalDocument
    {
        $branch = $document->branch;
        $allocated = false;
        $series = $document->series;
        $number = $document->number;

        try {
            if (filled($number) && filled($series) && $this->numberingService->numberIsTaken(
                $branch,
                $document->type,
                $series,
                (string) ($document->environment ?? $branch->fiscal_environment ?? 'homologation'),
                (int) $number,
                $document->id,
            )) {
                throw ValidationException::withMessages([
                    'fiscal' => 'Esta numeração já está em outro documento fiscal e não pode ser transmitida de novo.',
                ]);
            }

            if (blank($number)) {
                $allocation = $this->numberingService->allocate($branch, $document->type, $series);
                $number = $allocation['number'];
                $series = $allocation['series'];
                $allocated = true;

                $document->update([
                    'number' => $number,
                    'series' => $series,
                    'environment' => $allocation['environment'],
                    'issue_date' => now()->toDateString(),
                ]);
                $document = $document->fresh();
            } elseif (blank($document->environment)) {
                $document->update(['environment' => $branch->fiscal_environment ?? 'homologation']);
                $document = $document->fresh();
            }

            $xml = $this->nfeMakeAdapter->build($document);
            $signedXml = $xml;

            if ($this->certificateService->hasCertificate($branch)) {
                try {
                    $tools = $this->makeTools($branch, $document->type);
                    $signedXml = $this->signXml($tools, $xml);
                } catch (\Throwable $exception) {
                    if (! $this->shouldFake()) {
                        throw $exception;
                    }
                }
            } elseif (! $this->shouldFake()) {
                throw ValidationException::withMessages(
                    $this->certificateService->missing($branch, $document->type),
                );
            }

            if (! $this->shouldFake() && $this->guardRealSend($document, $signedXml, $fromQueue)) {
                return $document->fresh();
            }

            $document->update([
                'status' => 'pending',
                'xml_content' => $signedXml,
                'model' => $document->type === FiscalDocumentType::Nfce ? '65' : '55',
            ]);

            if ($this->shouldFake()) {
                return $this->fakeAuthorizeNfe($document->fresh(), $signedXml);
            }

            $tools = $this->makeTools($branch, $document->type);

            // Lote com uma única NF-e/NFC-e precisa de retorno síncrono.
            // Assíncrono nesse caso é rejeitado pela SEFAZ (cStat 452).
            $indSinc = 1;
            $idLote = str_pad((string) now()->timestamp, 15, '0', STR_PAD_LEFT);
            $response = $tools->sefazEnviaLote([$signedXml], $idLote, $indSinc);

            if ($indSinc === 1) {
                return $this->handleNfeAuthorizationResponse($document, $signedXml, $response);
            }

            $std = new Standardize($response);
            $ret = $std->toStd();
            $receipt = $ret->infRec->nRec ?? null;

            $document->update([
                'receipt' => $receipt,
                'status_code' => (string) ($ret->cStat ?? ''),
                'status_message' => (string) ($ret->xMotivo ?? ''),
            ]);

            if ($receipt) {
                ConsultNfeReceiptJob::dispatch(tenant('id'), $document->id)->delay(now()->addSeconds(30));
            }

            $this->broadcastUpdate($document);

            return $document->fresh();
        } catch (SefazRateLimitedException|ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            if ($allocated && $number && $series) {
                $this->numberingService->release($branch, $document->type, $series, $number, $document->id);
            }

            return $this->persistTransmissionRejection($document, $exception);
        }
    }

    private function transmitNfse(FiscalDocument $document): FiscalDocument
    {
        $branch = $document->branch;
        $allocated = false;
        $series = $document->series;
        $number = $document->number;

        try {
            if (filled($number) && filled($series) && $this->numberingService->numberIsTaken(
                $branch,
                FiscalDocumentType::Nfse,
                $series,
                (string) ($document->environment ?? $branch->fiscal_environment ?? 'homologation'),
                (int) $number,
                $document->id,
            )) {
                throw ValidationException::withMessages([
                    'fiscal' => 'Esta numeração já está em outro documento fiscal e não pode ser transmitida de novo.',
                ]);
            }

            if (blank($number)) {
                $allocation = $this->numberingService->allocate($branch, FiscalDocumentType::Nfse, $series);
                $number = $allocation['number'];
                $series = $allocation['series'];
                $allocated = true;

                $document->update([
                    'number' => $number,
                    'series' => $series,
                    'environment' => $allocation['environment'],
                    'issue_date' => now()->toDateString(),
                ]);
                $document = $document->fresh();
            } elseif (blank($document->environment)) {
                $document->update(['environment' => $branch->fiscal_environment ?? 'homologation']);
                $document = $document->fresh();
            }

            $result = $this->nfseDpsAdapter->emit($document);

            $document->update([
                'status' => $result['status'],
                'access_key' => $result['access_key'] ?? $document->access_key,
                'protocol' => $result['protocol'] ?? null,
                'xml_content' => $result['xml'] ?? $document->xml_content,
                'status_code' => $result['status_code'] ?? null,
                'status_message' => $result['status_message'] ?? null,
                'authorized_at' => $result['status'] === 'authorized' ? now() : null,
            ]);

            $document = $document->fresh();
            $this->broadcastUpdate($document);
            $this->notifyIfFiscalAuthorized($document);

            return $document;
        } catch (\Throwable $exception) {
            if ($allocated && $number && $series) {
                $this->numberingService->release($branch, FiscalDocumentType::Nfse, $series, $number, $document->id);
            }

            return $this->persistTransmissionRejection($document, $exception);
        }
    }

    /**
     * A validação do XML (e qualquer falha antes do retorno da SEFAZ) precisa
     * permanecer no documento. Relançar a exceção desfaria o update dentro
     * da transação de faturamento.
     */
    private function persistTransmissionRejection(FiscalDocument $document, \Throwable $exception): FiscalDocument
    {
        if (! $exception instanceof InvalidArgumentException && ! $exception instanceof ValidatorException) {
            report($exception);
        }

        $document->update([
            'status' => 'rejected',
            'status_code' => null,
            'status_message' => $this->transmissionRejectionMessage($exception),
        ]);

        $document = $document->fresh();
        $this->broadcastUpdate($document);
        $this->notifyIfFiscalRejected($document);

        return $document;
    }

    private function transmissionRejectionMessage(\Throwable $exception): string
    {
        $message = trim($exception->getMessage());

        if ($message === '') {
            return 'A nota foi rejeitada na validação.';
        }

        if (mb_strlen($message) > 65000) {
            return mb_substr($message, 0, 65000);
        }

        return $message;
    }

    private function handleNfeAuthorizationResponse(
        FiscalDocument $document,
        string $signedXml,
        string $response,
    ): FiscalDocument {
        $std = new Standardize($response);
        $ret = $std->toStd();
        $cStat = (string) ($ret->cStat ?? '');
        $xMotivo = (string) ($ret->xMotivo ?? '');

        if ($cStat === '104' && isset($ret->protNFe)) {
            $prot = $ret->protNFe;
            $cStat = (string) ($prot->infProt->cStat ?? $cStat);
            $xMotivo = (string) ($prot->infProt->xMotivo ?? $xMotivo);
        }

        if ($cStat === '656') {
            return $this->registerConsumoIndevido($document, $xMotivo);
        }

        if (in_array($cStat, ['100', '150'], true)) {
            $authorizedXml = Complements::toAuthorize($signedXml, $response);
            $infProt = $ret->protNFe->infProt ?? $ret->infProt ?? null;

            $document->update([
                'status' => 'authorized',
                'access_key' => (string) ($infProt->chNFe ?? $document->access_key),
                'protocol' => (string) ($infProt->nProt ?? ''),
                'xml_content' => $authorizedXml,
                'status_code' => $cStat,
                'status_message' => $xMotivo,
                'authorized_at' => now(),
            ]);
        } elseif (in_array($cStat, ['110', '301', '302'], true)) {
            $document->update([
                'status' => 'rejected',
                'status_code' => $cStat,
                'status_message' => $xMotivo,
            ]);
        } elseif ($cStat === '105') {
            $document->update([
                'status' => 'pending',
                'status_code' => $cStat,
                'status_message' => $xMotivo,
            ]);
        } else {
            $document->update([
                'status' => 'rejected',
                'status_code' => $cStat,
                'status_message' => $xMotivo,
            ]);
        }

        $document = $document->fresh();
        $this->broadcastUpdate($document);
        if ($document->status === 'authorized') {
            $this->notifyIfFiscalAuthorized($document);
        } elseif ($document->status === 'rejected') {
            $this->notifyIfFiscalRejected($document);
        }

        return $document;
    }

    private function fakeAuthorizeNfe(FiscalDocument $document, string $signedXml): FiscalDocument
    {
        $chave = $this->extractOrGenerateAccessKey($signedXml);
        $protocol = 'FAKE'.now()->format('YmdHis');
        $fakeResponse = $this->buildFakeAuthorizationResponse($chave, $protocol);

        try {
            $authorizedXml = Complements::toAuthorize($signedXml, $fakeResponse);
        } catch (\Throwable) {
            $authorizedXml = $signedXml;
        }

        $document->update([
            'status' => 'authorized',
            'access_key' => $chave,
            'protocol' => $protocol,
            'xml_content' => $authorizedXml,
            'status_code' => '100',
            'status_message' => 'Autorizado (ambiente fake)',
            'authorized_at' => now(),
        ]);

        $document = $document->fresh();
        $this->broadcastUpdate($document);
        $this->notifyIfFiscalAuthorized($document);

        return $document;
    }

    private function notifyIfFiscalAuthorized(FiscalDocument $document): void
    {
        if ($document->status !== 'authorized') {
            return;
        }

        app(DomainNotificationDispatcher::class)->fiscalDocumentAuthorized($document);
    }

    private function notifyIfFiscalRejected(FiscalDocument $document): void
    {
        if ($document->status !== 'rejected') {
            return;
        }

        app(DomainNotificationDispatcher::class)->fiscalDocumentRejected($document);
    }

    private function makeTools(mixed $branch, FiscalDocumentType $type): Tools
    {
        $configJson = $this->certificateService->buildToolsConfigJson($branch);
        $certificate = $this->certificateService->readCertificate($branch);

        $tools = new Tools($configJson, $certificate);
        $tools->model($type === FiscalDocumentType::Nfce ? '65' : '55');
        $tools->setVerAplic(config('fiscal.ver_aplic', 'GestaoHub/1.0'));

        if ($this->shouldFake()) {
            $soap = new SoapFake;
            $soap->disableCertValidation(true);
            $tools->loadSoapClass($soap);
        }

        return $tools;
    }

    private function signXml(Tools $tools, string $xml): string
    {
        try {
            return $tools->signNFe($xml);
        } catch (\Throwable $exception) {
            if ($this->shouldFake()) {
                return $xml;
            }

            throw new InvalidArgumentException('Falha ao assinar NF-e: '.$exception->getMessage());
        }
    }

    private function shouldFake(): bool
    {
        return (bool) config('fiscal.sefaz.fake', true);
    }

    private function extractOrGenerateAccessKey(string $xml): string
    {
        if (preg_match('/Id="NFe(\d{44})"/', $xml, $matches)) {
            return $matches[1];
        }

        return str_pad((string) random_int(0, 99999999999999999999999999999999999999999999), 44, '0', STR_PAD_LEFT);
    }

    private function buildFakeAuthorizationResponse(string $chave, string $protocol): string
    {
        $dhRecbto = now()->format('Y-m-d\TH:i:sP');

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<retEnviNFe xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00">
  <tpAmb>2</tpAmb>
  <verAplic>GestaoHub/1.0</verAplic>
  <cStat>104</cStat>
  <xMotivo>Lote processado</xMotivo>
  <protNFe versao="4.00">
    <infProt>
      <tpAmb>2</tpAmb>
      <verAplic>GestaoHub/1.0</verAplic>
      <chNFe>{$chave}</chNFe>
      <dhRecbto>{$dhRecbto}</dhRecbto>
      <nProt>{$protocol}</nProt>
      <digVal>fake</digVal>
      <cStat>100</cStat>
      <xMotivo>Autorizado o uso da NF-e</xMotivo>
    </infProt>
  </protNFe>
</retEnviNFe>
XML;
    }

    /**
     * @return bool Verdadeiro quando a nota ficou na fila e a SEFAZ não foi chamada.
     */
    private function guardRealSend(FiscalDocument $document, string $signedXml, bool $fromQueue): bool
    {
        $document->loadMissing('branch');
        $cnpj = (string) ($document->branch?->document_digits ?? '');
        $this->absorbOpenConsumoIndevido($document);
        $cooldown = $this->consumptionGuard->cooldownMessage($cnpj);
        if ($cooldown !== null) {
            if ($fromQueue) {
                throw new SefazRateLimitedException(max(1, $this->consumptionGuard->cooldownRemainingSeconds($cnpj)));
            }

            throw ValidationException::withMessages(['fiscal' => $cooldown]);
        }

        $hash = $this->consumptionGuard->payloadHash($signedXml);
        $resendWait = $this->consumptionGuard->secondsUntilResend($document->id, $hash);
        if ($resendWait > 0) {
            if ($fromQueue) {
                throw new SefazRateLimitedException($resendWait);
            }

            throw ValidationException::withMessages([
                'fiscal' => 'Esta NF-e já foi enviada à SEFAZ. Aguarde '.$resendWait.' segundos. Um novo envio agora é consumo indevido.',
            ]);
        }

        $slotWait = $this->consumptionGuard->secondsUntilSlot($cnpj);
        if ($slotWait > 0) {
            if ($fromQueue) {
                throw new SefazRateLimitedException($slotWait);
            }

            if (tenancy()->initialized) {
                TransmitFiscalDocumentJob::dispatch(tenant('id'), $document->id)
                    ->delay(now()->addSeconds($slotWait));
            }

            $document->update([
                'status' => 'pending',
                'status_message' => 'Na fila de transmissão. A SEFAZ será chamada em '.$slotWait.' segundos para não estourar o limite do ambiente.',
            ]);
            $this->broadcastUpdate($document->fresh());

            return true;
        }

        $this->consumptionGuard->rememberSend($document->id, $hash);

        return false;
    }

    private function registerConsumoIndevido(FiscalDocument $document, string $reason): FiscalDocument
    {
        $document->loadMissing('branch');
        $cnpj = (string) ($document->branch?->document_digits ?? '');
        $until = $this->consumptionGuard->recordConsumoIndevido($cnpj);
        $when = $until->timezone(config('app.timezone'))->format('d/m H:i');
        $scheduled = $this->consumptionGuard->claimAutomaticRetry($document->id);
        $message = trim($reason).' Novo envio manual prolonga o bloqueio. ';
        $message .= $scheduled
            ? 'Reenvio automático único em '.$when.'.'
            : 'O reenvio automático já está agendado.';

        $metadata = $document->metadata ?? [];
        $metadata['consumo_indevido_at'] = now()->toIso8601String();

        $document->update([
            'status' => 'rejected',
            'status_code' => '656',
            'status_message' => $message,
            'metadata' => $metadata,
        ]);

        if ($scheduled && tenancy()->initialized) {
            TransmitFiscalDocumentJob::dispatch(tenant('id'), $document->id)->delay($until);
        }

        $document = $document->fresh();
        $this->broadcastUpdate($document);
        $this->notifyIfFiscalRejected($document);

        return $document;
    }

    private function absorbOpenConsumoIndevido(FiscalDocument $document): void
    {
        $document->loadMissing('branch');
        $cnpj = (string) ($document->branch?->document_digits ?? '');
        if ($cnpj === '') {
            return;
        }

        $rejectedAt = $this->latestConsumoIndevidoAt($document);
        $minutes = max(1, (int) config('fiscal.consumption.cooldown_minutes', 60));
        $stillBlocking = $rejectedAt !== null
            && Carbon::parse($rejectedAt)->addMinutes($minutes)->greaterThan(now());

        if ($stillBlocking) {
            $this->consumptionGuard->absorbStoredRejection($cnpj, $rejectedAt);

            return;
        }

        // updated_at muda a cada gravação da nota e não é o horário da SEFAZ.
        $this->consumptionGuard->forgetCooldown($cnpj);
    }

    private function latestConsumoIndevidoAt(FiscalDocument $document): ?string
    {
        $stamps = FiscalDocument::query()
            ->where('branch_id', $document->branch_id)
            ->where('status_code', '656')
            ->get(['metadata'])
            ->map(function (FiscalDocument $stored): ?string {
                $metadata = $stored->metadata;
                $at = is_array($metadata) ? ($metadata['consumo_indevido_at'] ?? null) : null;

                return is_string($at) && $at !== '' ? $at : null;
            })
            ->filter();

        if ($stamps->isEmpty()) {
            return null;
        }

        return $stamps->sort()->last();
    }

    private function broadcastUpdate(FiscalDocument $document): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        FiscalDocumentUpdated::dispatch(
            tenant('id'),
            $document->id,
            $document->status,
            $document->access_key,
            $document->status_message,
        );
    }
}
