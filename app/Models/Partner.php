<?php

namespace App\Models;

use App\Enums\PartnerType;
use App\Enums\RecordOrigin;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasStatusDefinition;
use App\Models\Concerns\NormalizesBrazilianAttributes;
use App\Models\Concerns\PurgesExclusiveChildrenOnSoftDelete;
use App\Support\Brazilian\BrazilianInputNormalizer;
use App\Support\Fiscal\TpEnteGov;
use App\Support\UniqueKeyNormalizer;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Partner extends Model
{
    use HasAttachments;
    use HasStatusDefinition;
    use LogsActivity;
    use NormalizesBrazilianAttributes;
    use PurgesExclusiveChildrenOnSoftDelete;
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'type',
        'name',
        'legal_name',
        'trade_name',
        'document',
        'document_digits',
        'foreign_document',
        'foreign_document_key',
        'email',
        'phone',
        'phone_digits',
        'whatsapp',
        'whatsapp_digits',
        'whatsapp_country_code',
        'credit_limit',
        'status',
        'record_origin',
        'is_lead',
        'is_client',
        'is_supplier',
        'is_carrier',
        'is_representative',
        'is_employee',
        'state_registration',
        'municipal_registration',
        'identity_document',
        'birth_date',
        'icms_taxpayer_type',
        'ind_ie_dest',
        'ind_final',
        'withholds_iss',
        'is_simples_nacional',
        'is_ibscbs_taxpayer',
        'suframa',
        'legal_nature_code',
        'legal_nature_label',
        'tp_ente_gov',
        'is_public_law',
        'is_public_company',
        'nif',
        'c_nao_nif',
        'website',
        'phone_2',
        'commercial_responsible_id',
        'partner_origin_id',
        'partner_classification_id',
        'allow_credit_exceed',
        'internal_notes',
        'public_notes',
        'merged_into_id',
        'custom_fields',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'type' => PartnerType::class,
            'record_origin' => RecordOrigin::class,
            'credit_limit' => 'decimal:2',
            'is_lead' => 'boolean',
            'is_client' => 'boolean',
            'is_supplier' => 'boolean',
            'is_carrier' => 'boolean',
            'is_representative' => 'boolean',
            'is_employee' => 'boolean',
            'allow_credit_exceed' => 'boolean',
            'ind_final' => 'boolean',
            'withholds_iss' => 'boolean',
            'is_simples_nacional' => 'boolean',
            'is_ibscbs_taxpayer' => 'boolean',
            'is_public_law' => 'boolean',
            'is_public_company' => 'boolean',
            'tp_ente_gov' => 'integer',
            'custom_fields' => 'array',
        ];
    }

    protected function document(): Attribute
    {
        return $this->normalizedDocument();
    }

    protected function phone(): Attribute
    {
        return $this->normalizedPhone();
    }

    protected function phone2(): Attribute
    {
        return $this->normalizedPhone();
    }

    protected function whatsapp(): Attribute
    {
        return $this->normalizedPhone();
    }

    /**
     * Esfera derivada de tpEnteGov (somente leitura — não persiste coluna própria).
     */
    protected function publicSphere(): Attribute
    {
        return Attribute::get(fn (): string => TpEnteGov::sphereSlug(
            isset($this->attributes['tp_ente_gov']) ? (int) $this->attributes['tp_ente_gov'] : null
        ));
    }

    protected static function booted(): void
    {
        static::creating(function (Partner $partner) {
            if (empty($partner->uuid)) {
                $partner->uuid = (string) Str::uuid();
            }
        });

        static::saving(function (Partner $partner) {
            if ($partner->isDirty('document') || ($partner->document_digits === null && filled($partner->document))) {
                $digits = BrazilianInputNormalizer::digitsOnly($partner->document);
                $partner->document_digits = ($digits !== null && $digits !== '') ? $digits : null;
            }

            if ($partner->isDirty('phone') || ($partner->phone_digits === null && filled($partner->phone))) {
                $digits = BrazilianInputNormalizer::digitsOnly($partner->phone);
                $partner->phone_digits = ($digits !== null && $digits !== '') ? $digits : null;
            }

            if ($partner->isDirty('whatsapp') || ($partner->whatsapp_digits === null && filled($partner->whatsapp))) {
                $digits = BrazilianInputNormalizer::digitsOnly($partner->whatsapp);
                $partner->whatsapp_digits = ($digits !== null && $digits !== '') ? $digits : null;
            }

            if ($partner->isDirty('foreign_document')) {
                $key = UniqueKeyNormalizer::normalizeLookupName($partner->foreign_document);
                $partner->foreign_document_key = $key !== null ? strtoupper($key) : null;
            }
        });

        static::deleting(function (Partner $partner) {
            if (method_exists($partner, 'isForceDeleting') && $partner->isForceDeleting()) {
                return;
            }

            // Libera CPF/CNPJ para novo cadastro após exclusão lógica.
            if ($partner->document_digits !== null) {
                $partner->document_digits = null;
                $partner->saveQuietly();
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(PartnerContact::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(PartnerAddress::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(PartnerRole::class);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(PartnerBankAccount::class);
    }

    public function endereco(): HasOne
    {
        return $this->hasOne(PartnerAddress::class)->where('is_primary', true);
    }

    public function enderecos(): HasMany
    {
        return $this->hasMany(PartnerAddress::class)->where('is_primary', false);
    }

    public function contato(): HasOne
    {
        return $this->hasOne(PartnerContact::class)->where('is_primary', true);
    }

    public function contatos(): HasMany
    {
        return $this->hasMany(PartnerContact::class)->where('is_primary', false);
    }

    public function contaCorrente(): HasOne
    {
        return $this->hasOne(PartnerBankAccount::class)->where('is_primary', true);
    }

    public function contasCorrentes(): HasMany
    {
        return $this->hasMany(PartnerBankAccount::class)->where('is_primary', false);
    }

    public function commercialResponsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'commercial_responsible_id');
    }

    public function partnerOrigin(): BelongsTo
    {
        return $this->belongsTo(PartnerOrigin::class);
    }

    public function partnerClassification(): BelongsTo
    {
        return $this->belongsTo(PartnerClassification::class);
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'merged_into_id');
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function fieldTechnician(): HasOne
    {
        return $this->hasOne(FieldTechnician::class)->whereNull('archived_at');
    }

    protected function exclusiveChildRelations(): array
    {
        return ['contacts', 'addresses', 'bankAccounts', 'roles', 'comments', 'attachments'];
    }

    /**
     * Relações carregadas nas listagens (colunas de endereço/contato/conta principal).
     *
     * @return array<int, string>
     */
    public static function listEagerLoads(): array
    {
        return [
            'partnerOrigin:id,name',
            'partnerClassification:id,name',
            'endereco:id,partner_id,type,zip_code,street,number,complement,neighborhood,city,state,country',
            'contato:id,partner_id,name,role,email,phone,whatsapp',
            'contaCorrente:id,partner_id,bank_code,bank_name,agency,account_number,account_type,pix_key',
        ];
    }
}
