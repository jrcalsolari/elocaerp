<?php

namespace App\Ai\Support;

use App\Ai\Catalog\PartnerFieldCatalog;
use App\Enums\EntityType;
use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\Role\StoreCarrierPartnerRequest;
use App\Http\Requests\Partner\Role\StoreClientPartnerRequest;
use App\Http\Requests\Partner\Role\StoreEmployeePartnerRequest;
use App\Http\Requests\Partner\Role\StoreLeadPartnerRequest;
use App\Http\Requests\Partner\Role\StorePartnerRoleRequest;
use App\Http\Requests\Partner\Role\StoreRepresentativePartnerRequest;
use App\Http\Requests\Partner\Role\StoreSupplierPartnerRequest;
use App\Http\Requests\Partner\StorePartnerRequest;
use App\Models\PartnerClassification;
use App\Models\PartnerOrigin;
use App\Models\User;
use App\Services\Partner\PartnerService;
use App\Services\Status\StatusService;
use App\Support\Brazilian\BrazilianInputNormalizer;
use App\Support\Partner\PartnerRoleFieldSchema;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PartnerPayloadValidator
{
    public function __construct(
        private readonly PartnerService $partnerService,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validate(array $payload, ?PartnerRoleKind $role = null): array
    {
        $payload = $this->partnerService->prepareForStorage(
            $this->applyRoleDefaults($payload, $role),
        );

        $formRequest = $this->storeRequestForRole($role);
        $rules = $formRequest->rules();
        $messages = array_merge(
            (new StorePartnerRequest)->messages(),
            $role ? PartnerRoleFieldSchema::validationMessages($role) : [],
        );

        $validator = Validator::make($payload, $rules, $messages);

        if ($role) {
            $validator->addCustomAttributes($this->attributeLabels());
        }

        if ($validator->fails()) {
            return [
                'valid' => false,
                'errors' => collect($validator->errors()->all())->values()->all(),
                'payload' => $payload,
            ];
        }

        return [
            'valid' => true,
            'errors' => [],
            'payload' => $validator->validated(),
        ];
    }

    private function storeRequestForRole(?PartnerRoleKind $role): FormRequest
    {
        $class = match ($role) {
            PartnerRoleKind::Lead => StoreLeadPartnerRequest::class,
            PartnerRoleKind::Client => StoreClientPartnerRequest::class,
            PartnerRoleKind::Supplier => StoreSupplierPartnerRequest::class,
            PartnerRoleKind::Carrier => StoreCarrierPartnerRequest::class,
            PartnerRoleKind::Employee => StoreEmployeePartnerRequest::class,
            PartnerRoleKind::Representative => StoreRepresentativePartnerRequest::class,
            default => StorePartnerRequest::class,
        };

        /** @var StorePartnerRequest|StorePartnerRoleRequest $request */
        $request = new $class;

        return $request;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function applyRoleDefaults(array $payload, ?PartnerRoleKind $role): array
    {
        if (! $role) {
            return $payload;
        }

        $schema = PartnerRoleFieldSchema::for($role);
        $payload['type'] ??= $schema['defaultType'];
        $payload[$role->flagColumn()] = true;

        if (! isset($payload['name']) && isset($payload['legal_name'])) {
            $payload['name'] = ($payload['trade_name'] ?? '') ?: $payload['legal_name'];
        }

        if (! isset($payload['legal_name']) && isset($payload['name'])) {
            $payload['legal_name'] = $payload['name'];
        }

        $payload['status'] ??= 'active';

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array{label: string, value: string, source: string}>
     */
    public function previewRows(array $payload, ?PartnerRoleKind $role, array $sources = []): array
    {
        $payload = $this->partnerService->formatPayloadForDisplay(
            $this->applyRoleDefaults($payload, $role),
        );

        $catalog = app(PartnerFieldCatalog::class);
        $rows = [];
        $skipKeys = [
            'is_client', 'is_supplier', 'is_lead', 'is_carrier', 'is_employee',
            'is_representative', 'address',
            'partner_id', 'field_sources', 'payload',
        ];

        $partnerType = is_string($payload['type'] ?? null) ? $payload['type'] : null;

        foreach ($payload as $key => $value) {
            if (in_array($key, $skipKeys, true)) {
                continue;
            }

            if ($value === null || $value === '' || (is_array($value) && $value === [])) {
                continue;
            }

            $rows[] = [
                'label' => $catalog->labelForKey($key),
                'value' => $this->formatPreviewValue($key, $value, $partnerType),
                'source' => $sources[$key] ?? 'agente',
            ];
        }

        if ($role) {
            array_unshift($rows, [
                'label' => 'Papel',
                'value' => $role->labelSingular(),
                'source' => 'tela',
            ]);
        }

        return $rows;
    }

    private function formatPreviewValue(string $key, mixed $value, ?string $partnerType = null): string
    {
        if ($formatted = BrazilianInputNormalizer::formatForPreview($key, $value, $partnerType)) {
            return $formatted;
        }

        if ($key === 'credit_limit' && is_numeric($value)) {
            return 'R$ '.number_format((float) $value, 2, ',', '.');
        }

        if ($key === 'type' && is_string($value)) {
            return match ($value) {
                'pf' => 'Pessoa física',
                'pj' => 'Pessoa jurídica',
                'foreign' => 'Estrangeiro',
                default => $value,
            };
        }

        if ($key === 'addresses' && is_array($value)) {
            return collect($this->normalizeRecordList($value))
                ->map(fn (array $address) => $this->formatAddress($address))
                ->filter()
                ->implode("\n");
        }

        if ($key === 'contacts' && is_array($value)) {
            return collect($this->normalizeRecordList($value))
                ->map(function (array $contact) {
                    $phone = isset($contact['phone'])
                        ? (BrazilianInputNormalizer::formatForPreview('phone', $contact['phone']) ?? $contact['phone'])
                        : null;
                    $whatsapp = isset($contact['whatsapp'])
                        ? (BrazilianInputNormalizer::formatForPreview('whatsapp', $contact['whatsapp']) ?? $contact['whatsapp'])
                        : null;

                    $parts = array_filter([
                        $contact['name'] ?? null,
                        $contact['email'] ?? null,
                        $phone,
                        $whatsapp !== ($phone ?? null) ? $whatsapp : null,
                        isset($contact['is_primary']) ? ($contact['is_primary'] ? 'Principal' : null) : null,
                    ]);

                    return implode(' — ', $parts);
                })
                ->filter()
                ->implode("\n");
        }

        if ($key === 'bank_accounts' && is_array($value)) {
            return collect($this->normalizeRecordList($value))
                ->map(function (array $account) {
                    $parts = array_filter([
                        $account['bank_name'] ?? null,
                        isset($account['agency']) ? 'Ag. '.$account['agency'] : null,
                        isset($account['account_number']) ? 'Cc. '.$account['account_number'] : null,
                        $account['pix_key'] ?? null,
                    ]);

                    return implode(' · ', $parts);
                })
                ->filter()
                ->implode("\n");
        }

        if ($key === 'partner_origin_id' && is_string($value)) {
            return PartnerOrigin::query()->find($value)?->name ?? $value;
        }

        if ($key === 'partner_classification_id' && is_string($value)) {
            return PartnerClassification::query()->find($value)?->name ?? $value;
        }

        if ($key === 'commercial_responsible_id' && is_string($value)) {
            return User::query()->find($value)?->name ?? $value;
        }

        if ($key === 'status') {
            $definitions = app(StatusService::class)->getDefinitions(EntityType::Partner);
            $match = collect($definitions)->firstWhere('key', $value);

            return $match['label'] ?? (string) $value;
        }

        if ($key === 'custom_fields' && is_array($value)) {
            return collect($value)
                ->map(fn ($item, $cfKey) => app(PartnerFieldCatalog::class)->labelForKey('custom_fields.'.$cfKey).': '.$this->scalarToString($item))
                ->implode("\n");
        }

        if (is_bool($value)) {
            return $value ? 'Sim' : 'Não';
        }

        if (is_array($value)) {
            return $this->formatGenericArray($value);
        }

        return (string) $value;
    }

    /**
     * @param  array<int|string, mixed>  $value
     * @return array<int, array<string, mixed>>
     */
    private function normalizeRecordList(array $value): array
    {
        if ($value === []) {
            return [];
        }

        if (array_is_list($value)) {
            return array_values(array_filter($value, is_array(...)));
        }

        return [$value];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function formatGenericArray(array $data): string
    {
        return collect($data)
            ->map(function (mixed $item, string|int $itemKey) {
                $label = is_string($itemKey) ? $itemKey : '#'.($itemKey + 1);

                if (is_array($item)) {
                    return $label.': '.$this->formatGenericArray($item);
                }

                return $label.': '.$this->scalarToString($item);
            })
            ->implode('; ');
    }

    private function scalarToString(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Sim' : 'Não';
        }

        if ($value === null) {
            return '—';
        }

        return (string) $value;
    }

    /**
     * @param  array<string, mixed>  $address
     */
    private function formatAddress(array $address): string
    {
        $parts = [];

        if ($type = $address['type'] ?? null) {
            $parts[] = $this->formatAddressType((string) $type);
        }

        $streetLine = trim(implode(', ', array_filter([
            $address['street'] ?? null,
            isset($address['number']) ? 'nº '.$address['number'] : null,
            $address['complement'] ?? null,
        ])));

        if ($streetLine !== '') {
            $parts[] = $streetLine;
        }

        $districtLine = trim(implode(' — ', array_filter([
            $address['neighborhood'] ?? null,
            $address['city'] ?? null,
            $address['state'] ?? null,
        ])));

        if ($districtLine !== '') {
            $parts[] = $districtLine;
        }

        if ($zip = $this->formatZipCode($address['zip_code'] ?? null)) {
            $parts[] = $zip;
        }

        if (isset($address['is_primary']) && $address['is_primary']) {
            $parts[] = 'Principal';
        }

        return implode(' · ', $parts);
    }

    private function formatAddressType(string $type): string
    {
        $normalized = strtolower(trim($type));

        return match ($normalized) {
            'billing', 'cobranca', 'cobrança' => 'Cobrança',
            'delivery', 'entrega' => 'Entrega',
            'primary', 'principal', 'main' => 'Principal',
            'mailing', 'correspondencia', 'correspondência' => 'Correspondência',
            default => $type,
        };
    }

    private function formatZipCode(?string $zip): ?string
    {
        if ($zip === null || $zip === '') {
            return null;
        }

        $digits = preg_replace('/\D/', '', $zip) ?? '';

        if (strlen($digits) === 8) {
            return substr($digits, 0, 5).'-'.substr($digits, 5);
        }

        return $zip;
    }

    /**
     * @return array<string, string>
     */
    private function attributeLabels(): array
    {
        $catalog = app(PartnerFieldCatalog::class);
        $labels = [];

        foreach ($catalog->build(null) as $field) {
            $labels[$field['key']] = $field['label'];
        }

        return $labels;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function assertValidOrFail(array $payload, ?PartnerRoleKind $role = null): array
    {
        $result = $this->validate($payload, $role);

        if (! $result['valid']) {
            throw ValidationException::withMessages([
                'payload' => $result['errors'],
            ]);
        }

        return $result['payload'];
    }
}
