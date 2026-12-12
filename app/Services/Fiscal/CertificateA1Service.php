<?php

namespace App\Services\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Support\Storage\UserFileStorage;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use NFePHP\Common\Certificate;
use NFePHP\Common\Exception\CertificateException;

class CertificateA1Service
{
    public function storagePath(Branch $branch): string
    {
        return "certs/{$branch->id}.pfx";
    }

    public function hasCertificate(Branch $branch): bool
    {
        return filled($branch->certificate_path)
            && UserFileStorage::exists($branch->certificate_path);
    }

    /**
     * @return array{cnpj: string, valid_until: string|null}
     */
    public function store(Branch $branch, UploadedFile $file, string $password): array
    {
        $binary = file_get_contents($file->getRealPath());
        if ($binary === false) {
            throw ValidationException::withMessages([
                'certificate' => 'Não foi possível ler o arquivo do certificado.',
            ]);
        }

        try {
            $opened = $this->openPfx($binary, $password);
        } catch (CertificateException $exception) {
            throw ValidationException::withMessages([
                'certificate_password' => 'Senha do certificado inválida ou arquivo corrompido.',
            ]);
        }

        $certificate = $opened['certificate'];
        $binary = $opened['binary'];

        $certCnpj = preg_replace('/\D/', '', (string) $certificate->getCnpj());
        $branchCnpj = preg_replace('/\D/', '', (string) $branch->document_digits);

        if ($branchCnpj && $certCnpj && $certCnpj !== $branchCnpj) {
            throw ValidationException::withMessages([
                'certificate' => 'O CNPJ do certificado não corresponde ao CNPJ da filial.',
            ]);
        }

        if ($certificate->isExpired()) {
            throw ValidationException::withMessages([
                'certificate' => 'Certificado digital vencido.',
            ]);
        }

        $path = $this->storagePath($branch);
        UserFileStorage::put($path, $binary);

        $validUntil = $certificate->getValidTo()
            ? $certificate->getValidTo()->format('Y-m-d')
            : null;

        $branch->update([
            'certificate_path' => $path,
            'certificate_password' => $password,
            'certificate_valid_until' => $validUntil,
        ]);

        return [
            'cnpj' => $certCnpj,
            'valid_until' => $validUntil,
        ];
    }

    public function remove(Branch $branch): void
    {
        if ($branch->certificate_path) {
            UserFileStorage::delete($branch->certificate_path);
        }

        $branch->update([
            'certificate_path' => null,
            'certificate_password' => null,
            'certificate_valid_until' => null,
        ]);
    }

    public function readCertificate(Branch $branch): Certificate
    {
        if (! $this->hasCertificate($branch)) {
            throw ValidationException::withMessages([
                'branch.certificate' => 'Certificado A1 não configurado na filial.',
            ]);
        }

        $binary = UserFileStorage::get($branch->certificate_path) ?? '';

        try {
            $password = $branch->certificate_password;
        } catch (DecryptException) {
            throw ValidationException::withMessages([
                'branch.certificate' => 'Certificado A1 inválido ou senha incorreta.',
            ]);
        }

        if (blank($password)) {
            throw ValidationException::withMessages([
                'branch.certificate' => 'Certificado A1 não configurado na filial.',
            ]);
        }

        try {
            $certificate = $this->openPfx($binary, $password)['certificate'];
        } catch (CertificateException $exception) {
            throw ValidationException::withMessages([
                'branch.certificate' => 'Certificado A1 inválido ou senha incorreta.',
            ]);
        }

        if ($certificate->isExpired()) {
            throw ValidationException::withMessages([
                'branch.certificate' => 'Certificado A1 vencido.',
            ]);
        }

        return $certificate;
    }

    /**
     * @return array<string, mixed>
     */
    public function certificateInfo(Branch $branch): array
    {
        if (! $this->hasCertificate($branch)) {
            return [
                'configured' => false,
                'cnpj' => null,
                'valid_until' => null,
                'expires_soon' => false,
            ];
        }

        try {
            $certificate = $this->readCertificate($branch);
            $validUntil = $certificate->getValidTo()?->format('Y-m-d');

            return [
                'configured' => true,
                'cnpj' => preg_replace('/\D/', '', (string) $certificate->getCnpj()),
                'valid_until' => $validUntil ?? $branch->certificate_valid_until?->format('Y-m-d'),
                'expires_soon' => $branch->certificate_valid_until?->lte(now()->addDays(30)) ?? false,
            ];
        } catch (ValidationException) {
            return [
                'configured' => true,
                'cnpj' => null,
                'valid_until' => $branch->certificate_valid_until?->format('Y-m-d'),
                'expires_soon' => true,
                'invalid' => true,
            ];
        }
    }

    public function assertReady(Branch $branch, FiscalDocumentType $type): void
    {
        $errors = $this->missing($branch, $type);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @return array<string, string>
     */
    public function missing(Branch $branch, FiscalDocumentType $type): array
    {
        if (config('fiscal.sefaz.fake', true)) {
            return array_filter([
                ...$this->nfceBranchGaps($branch, $type),
                ...$this->nfseBranchGaps($branch, $type),
            ]);
        }

        return $this->setupRequirements($branch, $type);
    }

    /**
     * Pendências de configuração da filial para emissão (ignora bypass de homologação fake).
     *
     * @return array<string, string>
     */
    public function setupRequirements(Branch $branch, FiscalDocumentType $type): array
    {
        $errors = [];

        if (! $this->hasCertificate($branch)) {
            $errors['branch.certificate'] = 'Configure o certificado digital A1 na filial antes de transmitir documentos fiscais.';
        } else {
            try {
                $this->readCertificate($branch);
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $key => $messages) {
                    $errors[$key] = is_array($messages) ? ($messages[0] ?? '') : (string) $messages;
                }
            }
        }

        return array_filter([
            ...$errors,
            ...$this->nfceBranchGaps($branch, $type),
            ...$this->nfseBranchGaps($branch, $type),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function nfceBranchGaps(Branch $branch, FiscalDocumentType $type): array
    {
        if ($type !== FiscalDocumentType::Nfce) {
            return [];
        }

        if (blank($branch->csc) || blank($branch->csc_id)) {
            return [
                'branch.csc' => 'Informe o CSC e o ID do CSC na filial para emitir NFC-e.',
            ];
        }

        return [];
    }

    /**
     * @return array<string, string>
     */
    private function nfseBranchGaps(Branch $branch, FiscalDocumentType $type): array
    {
        if ($type !== FiscalDocumentType::Nfse) {
            return [];
        }

        if (blank($branch->municipal_registration)) {
            return [
                'branch.municipal_registration' => 'Informe a inscrição municipal da filial para emitir NFS-e.',
            ];
        }

        return [];
    }

    /**
     * @return array<string, string>
     */
    public function branchDaEventoEmitenteData(Branch $branch): array
    {
        $address = $branch->address ?? [];

        return [
            'razao' => (string) ($branch->trade_name ?: $branch->name),
            'logradouro' => (string) ($address['street'] ?? ''),
            'numero' => (string) ($address['number'] ?? 'S/N'),
            'complemento' => (string) ($address['complement'] ?? ''),
            'bairro' => (string) ($address['neighborhood'] ?? 'CENTRO'),
            'CEP' => preg_replace('/\D/', '', (string) ($address['zip_code'] ?? '')),
            'municipio' => (string) ($address['city'] ?? ''),
            'UF' => strtoupper((string) ($address['state'] ?? '')),
            'telefone' => preg_replace('/\D/', '', (string) ($branch->phone ?? '')),
            'email' => (string) ($branch->email ?? ''),
        ];
    }

    public function buildToolsConfigJson(Branch $branch): string
    {
        $branch->loadMissing([]);
        $address = $branch->address ?? [];
        $tpAmb = ($branch->fiscal_environment ?? 'homologation') === 'production' ? 1 : 2;

        return json_encode([
            'atualizacao' => now()->format('Y-m-d H:i:s'),
            'tpAmb' => $tpAmb,
            'razaosocial' => $branch->name,
            'cnpj' => preg_replace('/\D/', '', (string) $branch->document_digits),
            'siglaUF' => strtoupper((string) ($address['state'] ?? 'SP')),
            'schemes' => config('fiscal.schemes', 'PL_010_V1'),
            'versao' => config('fiscal.versao', '4.00'),
            'CSC' => $branch->csc ?? '',
            'CSCid' => $branch->csc_id ?? '',
            'aProxyConf' => [
                'proxyIp' => '',
                'proxyPort' => '',
                'proxyUser' => '',
                'proxyPass' => '',
            ],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * A1 files issued in Brazil are often PKCS#12 envelopes encrypted with RC2,
     * which OpenSSL 3 refuses inside openssl_pkcs12_read. The CLI can still open
     * them with -legacy; the readable AES envelope is what we keep.
     *
     * @return array{certificate: Certificate, binary: string}
     */
    private function openPfx(string $binary, string $password): array
    {
        try {
            return [
                'certificate' => Certificate::readPfx($binary, $password),
                'binary' => $binary,
            ];
        } catch (CertificateException $exception) {
            if (! str_contains($exception->getMessage(), 'unsupported')) {
                throw $exception;
            }
        }

        $modern = $this->repackageLegacyPfx($binary, $password);

        return [
            'certificate' => Certificate::readPfx($modern, $password),
            'binary' => $modern,
        ];
    }

    private function repackageLegacyPfx(string $binary, string $password): string
    {
        $directory = sys_get_temp_dir().'/locerp-pfx-'.bin2hex(random_bytes(8));

        if (! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new CertificateException('Impossivel ler o certificado.');
        }

        $input = $directory.'/in.pfx';
        $pem = $directory.'/cert.pem';
        $output = $directory.'/out.pfx';
        $passFile = $directory.'/pass';

        try {
            file_put_contents($input, $binary);
            file_put_contents($passFile, $password);
            chmod($passFile, 0600);

            $extracted = Process::timeout(20)->run([
                'openssl', 'pkcs12', '-legacy',
                '-in', $input,
                '-out', $pem,
                '-nodes',
                '-passin', 'file:'.$passFile,
            ]);

            $exported = $extracted->successful()
                ? Process::timeout(20)->run([
                    'openssl', 'pkcs12', '-export',
                    '-in', $pem,
                    '-out', $output,
                    '-passout', 'file:'.$passFile,
                    '-certpbe', 'AES-256-CBC',
                    '-keypbe', 'AES-256-CBC',
                    '-iter', '2048',
                ])
                : null;

            $modern = ($exported?->successful() && is_file($output)) ? file_get_contents($output) : false;

            if (! is_string($modern) || $modern === '') {
                throw new CertificateException('Impossivel ler o certificado.');
            }

            return $modern;
        } finally {
            foreach ([$pem, $passFile, $input, $output] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            @rmdir($directory);
        }
    }
}
