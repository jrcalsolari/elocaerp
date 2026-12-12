<?php

namespace App\Services\Fiscal;

use App\Models\FiscalDocument;
use InvalidArgumentException;
use NFSe\Config\Config;
use NFSe\Models\DPS;
use NFSe\Models\Prestador;
use NFSe\Models\Servico;
use NFSe\Models\Tomador;
use NFSe\Models\Valores;
use NFSe\Services\NFSeClient;

class NfseDpsAdapter
{
    public function __construct(
        private readonly CertificateA1Service $certificateService,
    ) {}

    /**
     * @return array{status: string, access_key?: string, protocol?: string, xml?: string, status_code?: string, status_message?: string}
     */
    public function emit(FiscalDocument $document): array
    {
        $document->loadMissing(['branch', 'partner', 'items']);

        if (! class_exists(NFSeClient::class)) {
            if (config('fiscal.sefaz.fake', true)) {
                return $this->fakeEmit($document);
            }

            throw new InvalidArgumentException('Pacote vagnerkaefer/nfse-nacional não instalado.');
        }

        if (config('fiscal.sefaz.fake', true)) {
            return $this->fakeEmit($document);
        }

        return $this->realEmit($document);
    }

    /**
     * @return array{status: string, access_key?: string, protocol?: string, xml?: string, status_code?: string, status_message?: string}
     */
    private function fakeEmit(FiscalDocument $document): array
    {
        $accessKey = '';
        for ($i = 0; $i < 50; $i++) {
            $accessKey .= (string) random_int(0, 9);
        }

        $dpsPayload = $document->dps_payload ?? [];
        $xml = $dpsPayload['dps_xml'] ?? '<?xml version="1.0"?><DPS/>';

        return [
            'status' => 'authorized',
            'access_key' => $accessKey,
            'protocol' => 'NFSE-FAKE-'.now()->format('YmdHis'),
            'xml' => $xml,
            'status_code' => '100',
            'status_message' => 'Autorizado (ambiente fake ADN)',
        ];
    }

    /**
     * @return array{status: string, access_key?: string, protocol?: string, xml?: string, status_code?: string, status_message?: string}
     */
    private function realEmit(FiscalDocument $document): array
    {
        $branch = $document->branch;
        $certificate = $this->certificateService->readCertificate($branch);
        $dpsPayload = $document->dps_payload ?? [];
        $taxSnapshot = $document->tax_snapshot ?? [];

        $config = new Config;
        $config->setCertificate($certificate);
        $config->setEnvironment(($branch->fiscal_environment ?? 'homologation') === 'production' ? 1 : 2);

        $client = new NFSeClient($config);

        $dps = new DPS;
        $dps->setTpAmb(($branch->fiscal_environment ?? 'homologation') === 'production' ? 1 : 2);
        $dps->setSerie((string) ($document->series ?? '900'));
        $dps->setNDPS((int) ($document->number ?? 1));
        $dps->setDCompet($document->competence_date?->format('Y-m-d') ?? now()->format('Y-m-d'));
        $dps->setTpEmit(1);
        $dps->setCLocEmi(preg_replace('/\D/', '', (string) ($branch->ibge_code ?? '')));

        $this->setPrestador($dps, $branch, $dpsPayload);
        $this->setTomador($dps, $document);
        $this->setServico($dps, $document, $dpsPayload, $taxSnapshot);
        $this->setValores($dps, $document, $dpsPayload);
        $this->setIbsCbs($dps, $dpsPayload);

        $response = $client->emitirNFSe($dps);

        return [
            'status' => ($response['sucesso'] ?? false) ? 'authorized' : 'rejected',
            'access_key' => $response['chave'] ?? null,
            'protocol' => $response['protocolo'] ?? null,
            'xml' => $response['xml'] ?? null,
            'status_code' => (string) ($response['codigo'] ?? ''),
            'status_message' => (string) ($response['mensagem'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $dpsPayload
     */
    private function setPrestador(DPS $dps, mixed $branch, array $dpsPayload): void
    {
        $prestador = new Prestador;
        $prestador->setCnpj(preg_replace('/\D/', '', (string) $branch->document_digits));
        $prestador->setInscricaoMunicipal($branch->municipal_registration ?? '');

        if ($regTrib = $dpsPayload['regTrib'] ?? null) {
            $prestador->setRegimeTributario($regTrib);
        }

        $dps->setPrestador($prestador);
    }

    private function setTomador(DPS $dps, FiscalDocument $document): void
    {
        $partner = $document->partner;
        if (! $partner) {
            return;
        }

        $address = $partner->addresses()->where('is_primary', true)->first();
        $tomador = new Tomador;
        $doc = preg_replace('/\D/', '', (string) ($partner->document_digits ?? ''));

        if (strlen($doc) === 11) {
            $tomador->setCpf($doc);
        } elseif ($doc) {
            $tomador->setCnpj($doc);
        }

        $tomador->setRazaoSocial($partner->name ?? 'TOMADOR');
        if ($address) {
            $tomador->setCodigoMunicipio(preg_replace('/\D/', '', (string) ($address->ibge_code ?? '')));
            $tomador->setUf(strtoupper((string) ($address->state ?? '')));
        }

        $dps->setTomador($tomador);
    }

    /**
     * @param  array<string, mixed>  $dpsPayload
     * @param  array<string, mixed>  $taxSnapshot
     */
    private function setServico(DPS $dps, FiscalDocument $document, array $dpsPayload, array $taxSnapshot): void
    {
        $inf = $dpsPayload['infDPS'] ?? [];
        $item = $document->items->first();

        $servico = new Servico;
        $servico->setCTribNac((string) ($inf['cTribNac'] ?? $taxSnapshot['c_trib_nac'] ?? '14.01'));
        $servico->setCNBS((string) ($item?->nbs ?? ''));
        $servico->setXDescServ($item?->description ?? 'Serviço prestado');
        $servico->setCLocPrestacao(preg_replace('/\D/', '', (string) ($document->branch?->ibge_code ?? '')));

        $tribMun = $dpsPayload['valores']['trib']['tribMun'] ?? [];
        if (is_array($tribMun)) {
            if (isset($tribMun['tribISSQN'])) {
                $servico->setTribISSQN((int) $tribMun['tribISSQN']);
            }
            if (isset($tribMun['tpRetISSQN'])) {
                $servico->setTpRetISSQN((int) $tribMun['tpRetISSQN']);
            }
        }

        $dps->setServico($servico);
    }

    /**
     * @param  array<string, mixed>  $dpsPayload
     */
    private function setValores(DPS $dps, FiscalDocument $document, array $dpsPayload): void
    {
        $valores = new Valores;
        $valores->setVServ((float) $document->gross_amount);
        $valores->setVDesc((float) ($dpsPayload['infDPS']['vDesc'] ?? 0));
        $dps->setValores($valores);
    }

    /**
     * @param  array<string, mixed>  $dpsPayload
     */
    private function setIbsCbs(DPS $dps, array $dpsPayload): void
    {
        $ibs = $dpsPayload['IBSCBS'] ?? null;
        if (! is_array($ibs)) {
            return;
        }

        if (method_exists($dps, 'setIbsCbs')) {
            $dps->setIbsCbs($ibs);
        }
    }
}
