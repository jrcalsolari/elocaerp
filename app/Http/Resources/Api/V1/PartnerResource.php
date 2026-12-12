<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Partner;
use App\Support\Api\ApiLabelPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Partner */
class PartnerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $labels = app(ApiLabelPresenter::class)->forPartner($this->resource);

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'type' => $labels['type'],
            'type_label' => $labels['type_label'],
            'name' => $this->name,
            'legal_name' => $this->legal_name,
            'trade_name' => $this->trade_name,
            'document' => $this->document,
            'foreign_document' => $this->foreign_document,
            'email' => $this->email,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'whatsapp_country_code' => $this->whatsapp_country_code,
            'phone_2' => $this->phone_2,
            'website' => $this->website,
            'credit_limit' => $this->credit_limit,
            'status' => $labels['status'],
            'status_label' => $labels['status_label'],
            'status_tone' => $labels['status_tone'],
            'is_lead' => $this->is_lead,
            'is_client' => $this->is_client,
            'is_supplier' => $this->is_supplier,
            'is_carrier' => $this->is_carrier,
            'is_representative' => $this->is_representative,
            'is_employee' => $this->is_employee,
            'state_registration' => $this->state_registration,
            'municipal_registration' => $this->municipal_registration,
            'identity_document' => $this->identity_document,
            'birth_date' => $this->birth_date?->format('Y-m-d'),
            'icms_taxpayer_type' => $this->icms_taxpayer_type,
            'ind_ie_dest' => $this->ind_ie_dest,
            'ind_final' => $this->ind_final,
            'is_simples_nacional' => $this->is_simples_nacional,
            'is_ibscbs_taxpayer' => $this->is_ibscbs_taxpayer,
            'suframa' => $this->suframa,
            'legal_nature_code' => $this->legal_nature_code,
            'legal_nature_label' => $this->legal_nature_label,
            'public_sphere' => $this->public_sphere,
            'tp_ente_gov' => $this->tp_ente_gov,
            'is_public_law' => $this->is_public_law,
            'is_public_company' => $this->is_public_company,
            'nif' => $this->nif,
            'c_nao_nif' => $this->c_nao_nif,
            'allow_credit_exceed' => $this->allow_credit_exceed,
            'internal_notes' => $this->internal_notes,
            'public_notes' => $this->public_notes,
            'commercial_responsible_id' => $this->commercial_responsible_id,
            'partner_origin_id' => $this->partner_origin_id,
            'partner_classification_id' => $this->partner_classification_id,
            'custom_fields' => $this->custom_fields,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'contacts' => PartnerContactResource::collection($this->whenLoaded('contacts')),
            'addresses' => PartnerAddressResource::collection($this->whenLoaded('addresses')),
            'bank_accounts' => PartnerBankAccountResource::collection($this->whenLoaded('bankAccounts')),
            'roles' => PartnerRoleResource::collection($this->whenLoaded('roles')),
        ];
    }
}
