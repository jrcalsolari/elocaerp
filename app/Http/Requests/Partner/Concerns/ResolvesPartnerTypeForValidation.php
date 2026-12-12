<?php

namespace App\Http\Requests\Partner\Concerns;

use App\Enums\PartnerType;
use App\Models\Partner;

trait ResolvesPartnerTypeForValidation
{
    protected function partnerTypeValueForValidation(): ?string
    {
        $type = $this->input('type');

        if ($type instanceof PartnerType) {
            return $type->value;
        }

        if (is_string($type) && $type !== '') {
            return $type;
        }

        $partner = $this->route('partner');

        if ($partner instanceof Partner) {
            return $partner->type?->value;
        }

        return null;
    }

    protected function birthDateProhibitedUnlessPf(): bool
    {
        return $this->partnerTypeValueForValidation() !== PartnerType::Pf->value;
    }

    /** @deprecated Use partnerTypeValueForValidation() — mantido para regras legadas */
    protected function effectivePartnerTypeValue(): ?string
    {
        return $this->partnerTypeValueForValidation();
    }
}
