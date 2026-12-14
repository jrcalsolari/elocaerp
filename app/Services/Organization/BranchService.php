<?php

namespace App\Services\Organization;

use App\Models\Branch;
use App\Services\Fiscal\FiscalEmissionReadinessService;
use App\Services\Integrations\ViaCepService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class BranchService
{
    public function __construct(
        private readonly BranchAttendanceService $attendanceService,
        private readonly ViaCepService $viaCep,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Branch
    {
        return DB::transaction(function () use ($data) {
            $attendance = $data['attendance'] ?? null;
            unset($data['attendance']);
            $this->assertCanEnableNfceEmission(new Branch, $data);

            if (! empty($data['is_main'])) {
                Branch::query()->update(['is_main' => false]);
            }

            $branch = Branch::query()->create($this->withAddressFromZipCode($data, []));

            if ($attendance) {
                $this->attendanceService->sync($branch, $attendance);
            } else {
                $this->attendanceService->seedDefaults($branch);
            }

            return $branch;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Branch $branch, array $data): Branch
    {
        return DB::transaction(function () use ($branch, $data) {
            $attendance = $data['attendance'] ?? null;
            unset($data['attendance']);
            $data = $this->withoutBlankSecrets($data);
            $this->assertCanEnableNfceEmission($branch, $data);

            if (! empty($data['is_main'])) {
                Branch::query()->where('id', '!=', $branch->id)->update(['is_main' => false]);
            }

            $branch->update($this->withAddressFromZipCode($data, (array) ($branch->address ?? []), $branch->ibge_code));

            if ($attendance !== null) {
                $this->attendanceService->sync($branch, $attendance);
            }

            return $branch->fresh();
        });
    }

    /**
     * Decisão de 2026-12-14: a NFC-e do PDV é ligada por filial. Só liga com certificado A1 válido, CSC, ID do CSC
     * e numeração da NFC-e; já ligada, a filial segue editável (o PDV acusa a pendência na transmissão).
     *
     * @param  array<string, mixed>  $data
     */
    private function assertCanEnableNfceEmission(Branch $branch, array $data): void
    {
        if (! filter_var($data['nfce_emission_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN) || $branch->nfce_emission_enabled) {
            return;
        }

        $candidate = (clone $branch)->fill(Arr::only($data, ['csc', 'csc_id', 'fiscal_environment']));
        // Resolvido aqui, não no construtor: FiscalEmissionReadinessService → CompanyOnboardingService → BranchService
        // fecharia um ciclo de injeção (estouro de pilha no container).
        $gaps = app(FiscalEmissionReadinessService::class)->nfcePdvGaps($candidate);

        if ($gaps !== []) {
            throw ValidationException::withMessages([
                'nfce_emission_enabled' => 'Não é possível ligar a NFC-e no PDV desta filial. '.implode(' ', $gaps),
            ]);
        }
    }

    /**
     * CSC e ID do CSC são ocultos na serialização da filial, então o form de edição nunca recebe o valor atual.
     * Vazio na edição significa "manter o gravado", como a senha do certificado; só um valor novo substitui.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutBlankSecrets(array $data): array
    {
        foreach (['csc', 'csc_id'] as $secret) {
            if (array_key_exists($secret, $data) && blank($data[$secret])) {
                unset($data[$secret]);
            }
        }

        return $data;
    }

    /**
     * Endereço enviado em parte (ex.: só o CEP) não apaga o restante; o CEP completa o que faltar,
     * inclusive o código IBGE do município exigido na NF-e/NFS-e. Sem ViaCEP, grava o que veio.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $storedAddress
     * @return array<string, mixed>
     */
    private function withAddressFromZipCode(array $data, array $storedAddress, ?string $storedIbge = null): array
    {
        if (! array_key_exists('address', $data) || ! is_array($data['address'])) {
            return $data;
        }

        $address = [...$storedAddress, ...$data['address']];
        $zipCode = (string) ($address['zip_code'] ?? '');
        $zipChanged = $zipCode !== '' && preg_replace('/\D/', '', $zipCode) !== preg_replace('/\D/', '', (string) ($storedAddress['zip_code'] ?? ''));
        $ibge = $data['ibge_code'] ?? $address['ibge_code'] ?? ($zipChanged ? null : $storedIbge);

        if ($zipCode !== '' && (blank($ibge) || $zipChanged)) {
            try {
                $found = $this->viaCep->lookup($zipCode);
            } catch (Throwable) {
                $found = null;
            }

            foreach (['street', 'neighborhood', 'city', 'state'] as $key) {
                if (blank($address[$key] ?? null) && filled($found[$key] ?? null)) {
                    $address[$key] = $found[$key];
                }
            }

            $ibge = filled($data['ibge_code'] ?? null) ? $data['ibge_code'] : ($found['ibge_code'] ?? $ibge);
        }

        $data['address'] = $address;

        if (filled($ibge)) {
            $address['ibge_code'] = $ibge;
            $data['address'] = $address;
            $data['ibge_code'] = $ibge;
        }

        return $data;
    }
}
