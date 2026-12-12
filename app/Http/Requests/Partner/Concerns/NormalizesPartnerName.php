<?php

namespace App\Http\Requests\Partner\Concerns;

trait NormalizesPartnerName
{
    protected function normalizePartnerName(): void
    {
        $legalName = trim((string) $this->input('legal_name', ''));
        $tradeName = trim((string) $this->input('trade_name', ''));
        $name = trim((string) $this->input('name', ''));

        $merge = [];

        if ($this->has('legal_name') || $this->has('name') || $this->has('trade_name')) {
            if ($legalName === '' && $name !== '') {
                $merge['legal_name'] = $name;
                $legalName = $name;
            }

            if ($legalName !== '') {
                $merge['name'] = $legalName;
            } elseif ($tradeName !== '') {
                $merge['name'] = $tradeName;
            } elseif ($name !== '') {
                $merge['name'] = $name;
            }
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }
}
