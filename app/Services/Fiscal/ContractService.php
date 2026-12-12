<?php

namespace App\Services\Fiscal;

use App\Models\CommercialDocument;
use App\Models\ContractTemplate;
use App\Services\PrintLayouts\Assemblers\CommercialAssembler;

class ContractService
{
    public function generateStub(ContractTemplate $template, CommercialDocument $document): string
    {
        $assembler = app(CommercialAssembler::class);
        $data = $assembler->fromContract($document, $template);

        return $data['contrato']['clausulas'] ?? '';
    }
}
