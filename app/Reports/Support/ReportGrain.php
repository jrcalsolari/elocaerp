<?php

namespace App\Reports\Support;

enum ReportGrain: string
{
    case Partner = 'partner';
    case Product = 'product';
    case CommercialDocument = 'commercial_document';
    case LineItem = 'line_item';
    case FinancialTitle = 'financial_title';
    case FinancialSettlement = 'financial_settlement';
    case OperationalCommitment = 'operational_commitment';
    case OperationalShipment = 'operational_shipment';
    case OperationalReturn = 'operational_return';
    case EquipmentRow = 'equipment_row';
}
