<?php

namespace App\Services\Partner;

use App\Enums\PartnerRoleKind;
use App\Enums\PartnerType;
use App\Models\AddressType;
use App\Models\Partner;
use App\Models\PartnerRole;
use App\Services\CustomField\CustomFieldService;
use App\Services\Form\FormFieldDefaultService;
use App\Services\Notifications\UserNotifier;
use App\Support\Activation\ActivationExecution;
use App\Support\Brazilian\BrazilianInputNormalizer;
use App\Support\Partner\PrimaryCollection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PartnerService
{
    public function __construct(
        private readonly CustomFieldService $customFields,
    ) {}

    /**
     * Query base para listagens genéricas de parceiros (sem mesclados).
     */
    public function queryAll(): Builder
    {
        return Partner::query()
            ->whereNull('merged_into_id')
            ->with(Partner::listEagerLoads());
    }

    /**
     * Query base filtrada por papel comercial.
     */
    public function queryForRole(PartnerRoleKind $role): Builder
    {
        return $this->queryAll()->where($role->flagColumn(), true);
    }

    /**
     * Aplica filtros simples usados pela API REST v1.
     */
    public function applyApiListFilters(Builder $query, ?string $search, ?string $status): Builder
    {
        if ($search) {
            $digits = preg_replace('/\D/', '', $search) ?? '';

            $query->where(function (Builder $builder) use ($search, $digits) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('document', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('whatsapp', 'like', "%{$search}%")
                    ->orWhere('legal_name', 'like', "%{$search}%")
                    ->orWhere('trade_name', 'like', "%{$search}%");

                if ($digits !== '') {
                    foreach (['document_digits', 'phone_digits', 'whatsapp_digits'] as $column) {
                        if (strlen($digits) >= 11) {
                            $builder->orWhere($column, $digits);
                        } else {
                            $builder->orWhere($column, 'like', "%{$digits}%");
                        }
                    }
                }
            });
        }

        if ($status) {
            $query->where('status', $status);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Partner
    {
        if ($existing = $this->findExistingByDocument($data['document'] ?? null, includeTrashed: true)) {
            return $this->reuseExistingPartner($existing, $data);
        }

        $scope = FormFieldDefaultService::scopeForPartnerPayload($data);
        $data = app(FormFieldDefaultService::class)->mergeMissingPartnerDefaults($data, $scope);

        $data = $this->prepareForStorage($data);

        try {
            return $this->insertPartner($data);
        } catch (UniqueConstraintViolationException|QueryException $exception) {
            if (! $this->isDuplicateDocumentException($exception)) {
                throw $exception;
            }

            $existing = $this->findExistingByDocument($data['document'] ?? null, includeTrashed: true)
                ?? $this->findBlockingPartnerByDocumentDigits(
                    BrazilianInputNormalizer::digitsOnly($data['document'] ?? null) ?? '',
                );

            if ($existing === null) {
                throw new \RuntimeException('Já existe parceiro cadastrado com este CPF/CNPJ.');
            }

            return $this->reuseExistingPartner($existing, $data);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Partner $partner, array $data): Partner
    {
        $data = $this->prepareForStorage($data);

        return DB::transaction(function () use ($partner, $data) {
            $roles = $data['roles'] ?? null;
            $contacts = $data['contacts'] ?? null;
            $addresses = $data['addresses'] ?? null;
            $bankAccounts = $data['bank_accounts'] ?? null;
            $customFieldValues = $data['custom_fields'] ?? null;
            unset($data['roles'], $data['contacts'], $data['addresses'], $data['bank_accounts'], $data['custom_fields']);

            $partner->update($data);

            if (is_array($roles)) {
                foreach ($roles as $roleKey) {
                    $this->assignRole($partner, $roleKey);
                }
            }

            if (is_array($contacts)) {
                $this->syncContacts($partner, $contacts);
            }

            if (is_array($addresses)) {
                $this->syncAddresses($partner, $addresses);
            }

            if (is_array($bankAccounts)) {
                $this->syncBankAccounts($partner, $bankAccounts);
            }

            if (is_array($customFieldValues) && $customFieldValues !== []) {
                $mergedCustomFields = array_merge($partner->custom_fields ?? [], $customFieldValues);
                $this->customFields->saveValues('partner', $partner->id, $customFieldValues);
                $partner->update(['custom_fields' => $mergedCustomFields]);
            }

            return $partner->fresh([
                'roles',
                'contacts',
                'addresses',
                'bankAccounts',
                'endereco',
                'enderecos',
                'contato',
                'contatos',
                'contaCorrente',
                'contasCorrentes',
            ]);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $contacts
     */
    protected function syncContacts(Partner $partner, array $contacts): void
    {
        $contacts = $this->preparePrimaryCollection(
            $contacts,
            [PrimaryCollection::class, 'isFilledContact'],
            'contacts',
            'Só é permitido um contato principal.',
            'Informe um contato principal antes de cadastrar outros contatos.',
        );

        $partner->contacts()->delete();

        foreach ($contacts as $contact) {
            if (empty($contact['name'])) {
                continue;
            }

            $contact = $this->prepareContactForStorage($contact);

            $partner->contacts()->create([
                'name' => $contact['name'],
                'role' => $contact['role'] ?? null,
                'email' => $contact['email'] ?? null,
                'phone' => $contact['phone'] ?? null,
                'whatsapp' => $contact['whatsapp'] ?? null,
                'whatsapp_country_code' => $contact['whatsapp_country_code'] ?? '55',
                'is_primary' => (bool) ($contact['is_primary'] ?? false),
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $addresses
     */
    protected function syncAddresses(Partner $partner, array $addresses): void
    {
        $addresses = $this->preparePrimaryCollection(
            $addresses,
            [PrimaryCollection::class, 'isFilledAddress'],
            'addresses',
            'Só é permitido um endereço principal.',
            'Informe um endereço principal antes de cadastrar outros endereços.',
        );

        $partner->addresses()->delete();

        foreach ($addresses as $address) {
            if (empty($address['street']) && empty($address['city']) && empty($address['zip_code'])) {
                continue;
            }

            $isPrimary = (bool) ($address['is_primary'] ?? false);

            $address = $this->prepareAddressForStorage($address);

            $partner->addresses()->create([
                'type' => $isPrimary ? AddressType::primaryName() : ($address['type'] ?? AddressType::primaryName()),
                'zip_code' => $address['zip_code'] ?? null,
                'street' => $address['street'] ?? null,
                'number' => $address['number'] ?? null,
                'complement' => $address['complement'] ?? null,
                'neighborhood' => $address['neighborhood'] ?? null,
                'city' => $address['city'] ?? null,
                'state' => $address['state'] ?? null,
                'ibge_code' => $address['ibge_code'] ?? null,
                'country' => $address['country'] ?? 'BR',
                'is_primary' => $isPrimary,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $bankAccounts
     */
    protected function syncBankAccounts(Partner $partner, array $bankAccounts): void
    {
        $bankAccounts = $this->preparePrimaryCollection(
            $bankAccounts,
            [PrimaryCollection::class, 'isFilledBankAccount'],
            'bank_accounts',
            'Só é permitida uma conta bancária principal.',
            'Informe uma conta bancária principal antes de cadastrar outras contas.',
        );

        $partner->bankAccounts()->delete();

        foreach ($bankAccounts as $account) {
            if (empty($account['bank_code']) && empty($account['account_number']) && empty($account['pix_key'])) {
                continue;
            }

            $partner->bankAccounts()->create([
                'bank_code' => $account['bank_code'] ?? null,
                'bank_name' => $account['bank_name'] ?? null,
                'agency' => $account['agency'] ?? null,
                'account_number' => $account['account_number'] ?? null,
                'account_type' => $account['account_type'] ?? 'checking',
                'pix_key' => $account['pix_key'] ?? null,
                'is_primary' => (bool) ($account['is_primary'] ?? false),
            ]);
        }
    }

    public function assignRole(Partner $partner, string $roleKey): PartnerRole
    {
        $booleanMap = [
            'lead' => 'is_lead',
            'client' => 'is_client',
            'customer' => 'is_client',
            'supplier' => 'is_supplier',
            'carrier' => 'is_carrier',
            'representative' => 'is_representative',
            'employee' => 'is_employee',
        ];

        if (isset($booleanMap[$roleKey])) {
            $partner->update([$booleanMap[$roleKey] => true]);
        }

        return $partner->roles()->firstOrCreate(['role_key' => $roleKey]);
    }

    /**
     * Evolui o mesmo cadastro de lead → cliente (RF-PAR-03 / RN-PAR-02).
     * Só faz upsert da flag; não cria outro parceiro.
     */
    public function convertLeadToClient(Partner $partner): Partner
    {
        return DB::transaction(function () use ($partner) {
            $this->assignRole($partner, 'client');

            activity()
                ->performedOn($partner)
                ->log('Lead tornado cliente');

            return $partner->fresh([
                'roles',
                'contacts',
                'addresses',
                'bankAccounts',
                'partnerOrigin',
                'partnerClassification',
            ]);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  callable(array<string, mixed>): bool  $isFilled
     * @return array<int, array<string, mixed>>
     */
    protected function preparePrimaryCollection(
        array $items,
        callable $isFilled,
        string $attribute,
        string $singlePrimaryMessage,
        string $primaryBeforeSecondaryMessage,
    ): array {
        $items = PrimaryCollection::promoteSoleFilledPrimary($items, $isFilled);

        PrimaryCollection::assertSinglePrimary($items, $attribute, $singlePrimaryMessage);
        PrimaryCollection::assertPrimaryBeforeSecondary(
            $items,
            $isFilled,
            $attribute,
            $primaryBeforeSecondaryMessage,
        );

        return $items;
    }

    /**
     * Busca parceiro ativo pelo CPF/CNPJ (com ou sem máscara).
     */
    public function findByDocument(?string $document): ?Partner
    {
        return $this->findExistingByDocument($document, includeTrashed: false);
    }

    /**
     * Busca parceiro pelo CPF/CNPJ, inclusive registros legados sem document_digits
     * e (opcionalmente) soft-deleted.
     */
    public function findExistingByDocument(?string $document, bool $includeTrashed = false): ?Partner
    {
        $digits = BrazilianInputNormalizer::digitsOnly($document);

        if ($digits === null || $digits === '') {
            return null;
        }

        $query = Partner::query()->whereNull('merged_into_id');

        if ($includeTrashed) {
            $query->withTrashed();
        }

        $eager = [
            'contacts',
            'addresses',
            'bankAccounts',
            'roles',
        ];

        $byDigitsQuery = clone $query;

        if (! $includeTrashed) {
            $byDigitsQuery->whereNull('merged_into_id');
        }

        $byDigits = $byDigitsQuery
            ->where('document_digits', $digits)
            ->with($eager)
            ->first();

        if ($byDigits !== null) {
            return $byDigits;
        }

        $documentQuery = clone $query;

        if (! $includeTrashed) {
            $documentQuery->whereNull('merged_into_id');
        }

        return $documentQuery
            ->whereNotNull('document')
            ->with($eager)
            ->get()
            ->first(fn (Partner $partner) => BrazilianInputNormalizer::documentsMatch(
                $partner->document,
                $document,
            ));
    }

    /**
     * Último recurso quando a unique de document_digits dispara mas o Eloquent não achou o registro.
     */
    public function findBlockingPartnerByDocumentDigits(string $digits): ?Partner
    {
        if ($digits === '') {
            return null;
        }

        return Partner::withTrashed()
            ->where('document_digits', $digits)
            ->first();
    }

    private function isDuplicateDocumentException(\Throwable $exception): bool
    {
        if ($exception instanceof UniqueConstraintViolationException) {
            return true;
        }

        return $exception instanceof QueryException
            && str_contains($exception->getMessage(), 'partners_document_digits_unique');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function reuseExistingPartner(Partner $existing, array $data): Partner
    {
        if ($existing->trashed()) {
            $existing->restore();
        }

        return $this->attachRolesAndUpdate($existing, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function insertPartner(array $data): Partner
    {
        $partner = DB::transaction(function () use ($data) {
            $roles = $data['roles'] ?? [];
            $contacts = $data['contacts'] ?? [];
            $addresses = $data['addresses'] ?? [];
            $bankAccounts = $data['bank_accounts'] ?? [];
            $customFieldValues = $data['custom_fields'] ?? [];
            unset($data['roles'], $data['contacts'], $data['addresses'], $data['bank_accounts'], $data['custom_fields']);

            $partner = Partner::query()->create($data);
            $wasRecentlyCreated = $partner->wasRecentlyCreated;

            foreach ($roles as $roleKey) {
                $this->assignRole($partner, $roleKey);
            }

            $this->syncContacts($partner, $contacts);
            $this->syncAddresses($partner, $addresses);
            $this->syncBankAccounts($partner, $bankAccounts);

            if (is_array($customFieldValues) && $customFieldValues !== []) {
                $this->customFields->saveValues('partner', $partner->id, $customFieldValues);
                $partner->update(['custom_fields' => $customFieldValues]);
            }

            $partner = $partner->fresh([
                'roles',
                'contacts',
                'addresses',
                'bankAccounts',
                'endereco',
                'enderecos',
                'contato',
                'contatos',
                'contaCorrente',
                'contasCorrentes',
            ]);
            $partner->wasRecentlyCreated = $wasRecentlyCreated;

            return $partner;
        });

        if (($partner->wasRecentlyCreated ?? false) && ! ActivationExecution::isActive()) {
            app(UserNotifier::class)->dispatch(
                'partner.created',
                'Parceiro criado',
                $partner->name,
                route('partners.clients.index'),
                auth()->id(),
            );
        }

        return $partner;
    }

    /**
     * Adiciona papéis a um parceiro existente (mesmo CPF/CNPJ) em vez de duplicar.
     *
     * @param  array<string, mixed>  $data
     */
    public function attachRolesAndUpdate(Partner $partner, array $data): Partner
    {
        $data = $this->stripFalseRoleFlags($data);

        return $this->update($partner, $data);
    }

    /**
     * Ignora flags de papel enviadas como false — preserva papéis já existentes.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function stripFalseRoleFlags(array $data): array
    {
        foreach (PartnerRoleKind::cases() as $kind) {
            $column = $kind->flagColumn();

            if (array_key_exists($column, $data) && ! $data[$column]) {
                unset($data[$column]);
            }
        }

        return $data;
    }

    /**
     * @return Collection<int, Partner>
     */
    public function detectDuplicates(Partner $partner): Collection
    {
        return Partner::query()
            ->where('id', '!=', $partner->id)
            ->whereNull('merged_into_id')
            ->get()
            ->filter(function (Partner $candidate) use ($partner) {
                if ($partner->document && BrazilianInputNormalizer::documentsMatch($candidate->document, $partner->document)) {
                    return true;
                }

                if ($partner->email && $candidate->email === $partner->email) {
                    return true;
                }

                $partnerPhone = BrazilianInputNormalizer::digitsOnly($partner->phone);

                return $partnerPhone !== null
                    && $partnerPhone === BrazilianInputNormalizer::digitsOnly($candidate->phone);
            })
            ->values();
    }

    public function merge(Partner $target, Partner $duplicate): Partner
    {
        return DB::transaction(function () use ($target, $duplicate) {
            $duplicate->update([
                'merged_into_id' => $target->id,
                'status' => 'merged',
                'document' => null,
                'document_digits' => null,
            ]);

            activity()
                ->performedOn($target)
                ->withProperties(['merged_partner_id' => $duplicate->id])
                ->log('Parceiro mesclado');

            return $target->fresh();
        });
    }

    /**
     * Formata campos brasileiros com máscara antes de gravar no banco.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepareForStorage(array $data): array
    {
        $data = BrazilianInputNormalizer::formatPartnerPayloadForStorage($data);

        if (array_key_exists('type', $data)) {
            $type = $data['type'];
            $typeValue = $type instanceof PartnerType ? $type->value : $type;

            if ($typeValue !== PartnerType::Pf->value) {
                $data['birth_date'] = null;
            }
        }

        if (isset($data['contacts']) && is_array($data['contacts'])) {
            $data['contacts'] = array_map(
                fn (mixed $contact) => is_array($contact) ? $this->prepareContactForStorage($contact) : $contact,
                $data['contacts'],
            );
        }

        if (isset($data['addresses']) && is_array($data['addresses'])) {
            $data['addresses'] = array_map(
                fn (mixed $address) => is_array($address) ? $this->prepareAddressForStorage($address) : $address,
                $data['addresses'],
            );
        }

        if (isset($data['address']) && is_array($data['address'])) {
            $data['address'] = $this->prepareAddressForStorage($data['address']);
        }

        return $data;
    }

    /** @alias prepareForStorage */
    public function normalizePayload(array $data): array
    {
        return $this->prepareForStorage($data);
    }

    /**
     * @param  array<string, mixed>  $contact
     * @return array<string, mixed>
     */
    public function prepareContactForStorage(array $contact): array
    {
        return BrazilianInputNormalizer::formatContactForStorage($contact);
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    public function prepareAddressForStorage(array $address): array
    {
        return BrazilianInputNormalizer::formatAddressForStorage($address);
    }

    /**
     * Preview IA — payload já sai formatado de prepareForStorage.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function formatPayloadForDisplay(array $data): array
    {
        return $this->prepareForStorage($data);
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    public function formatAddressForDisplay(array $address): array
    {
        if (array_key_exists('zip_code', $address)) {
            $address['zip_code'] = BrazilianInputNormalizer::formatForPreview('zip_code', $address['zip_code'])
                ?? $address['zip_code'];
        }

        return $address;
    }

    /**
     * @param  array<string, mixed>  $contact
     * @return array<string, mixed>
     */
    public function formatContactForDisplay(array $contact): array
    {
        foreach (['phone', 'whatsapp'] as $field) {
            if (! array_key_exists($field, $contact)) {
                continue;
            }

            $contact[$field] = BrazilianInputNormalizer::formatForPreview($field, $contact[$field])
                ?? $contact[$field];
        }

        return $contact;
    }

    public function formatDocumentForDisplay(?string $document, ?string $partnerType = null): ?string
    {
        return BrazilianInputNormalizer::formatDocument($document, $partnerType);
    }
}
