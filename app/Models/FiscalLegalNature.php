<?php

namespace App\Models;

use App\Support\Fiscal\TpEnteGov;
use Illuminate\Database\Eloquent\Casts\Attribute;

class FiscalLegalNature extends Model
{
    protected $table = 'fiscal_legal_natures';

    protected $fillable = [
        'code', 'description', 'is_public_law', 'is_public_company',
        'tp_ente_gov', 'active',
    ];

    protected function casts(): array
    {
        return [
            'is_public_law' => 'boolean',
            'is_public_company' => 'boolean',
            'active' => 'boolean',
            'tp_ente_gov' => 'integer',
        ];
    }

    protected function publicSphere(): Attribute
    {
        return Attribute::get(fn (): string => TpEnteGov::sphereSlug(
            isset($this->attributes['tp_ente_gov']) ? (int) $this->attributes['tp_ente_gov'] : null
        ));
    }
}
