import assetHelp from '@/tours/fieldHelp/asset';
import commercialDocumentHelp from '@/tours/fieldHelp/commercialDocument';
import financialTitleHelp from '@/tours/fieldHelp/financialTitle';
import inspectionHelp from '@/tours/fieldHelp/inspection';
import partnerHelp from '@/tours/fieldHelp/partner';
import productHelp from '@/tours/fieldHelp/product';
import shipmentHelp from '@/tours/fieldHelp/shipment';
import stockReturnHelp from '@/tours/fieldHelp/stockReturn';
import ticketHelp from '@/tours/fieldHelp/ticket';

const HELP_BY_ENTITY = {
    partner: partnerHelp,
    product: productHelp,
    asset: assetHelp,
    financial_title: financialTitleHelp,
    commercial_document: commercialDocumentHelp,
    ticket: ticketHelp,
    shipment: shipmentHelp,
    stock_return: stockReturnHelp,
    inspection: inspectionHelp,
};

export function resolveFieldHelp(entity, fieldKey) {
    const catalog = HELP_BY_ENTITY[entity];
    if (!catalog) {
        return null;
    }

    return catalog[fieldKey] ?? null;
}
