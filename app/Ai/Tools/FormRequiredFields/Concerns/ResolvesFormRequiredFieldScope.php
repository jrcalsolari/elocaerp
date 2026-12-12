<?php

namespace App\Ai\Tools\FormRequiredFields\Concerns;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;

trait ResolvesFormRequiredFieldScope
{
    protected function resolveScope(EntityType $entity, string $scopeValue): FormRequiredScope
    {
        if ($entity === EntityType::Product) {
            return FormRequiredScope::Product;
        }

        if ($entity === EntityType::Asset) {
            return FormRequiredScope::Asset;
        }

        if ($entity === EntityType::FinancialTitle) {
            return FormRequiredScope::tryFrom($scopeValue) ?? FormRequiredScope::Receivable;
        }

        if ($entity === EntityType::CommercialDocument) {
            return FormRequiredScope::tryFrom($scopeValue) ?? FormRequiredScope::Quotation;
        }

        if ($entity === EntityType::Shipment) {
            return FormRequiredScope::Shipment;
        }

        if ($entity === EntityType::StockReturn) {
            return FormRequiredScope::StockReturn;
        }

        if ($entity === EntityType::Inspection) {
            return FormRequiredScope::Inspection;
        }

        if ($entity === EntityType::Ticket) {
            return FormRequiredScope::Ticket;
        }

        return FormRequiredScope::tryFrom($scopeValue) ?? FormRequiredScope::Generic;
    }
}
