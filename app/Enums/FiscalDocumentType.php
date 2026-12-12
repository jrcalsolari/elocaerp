<?php

namespace App\Enums;

enum FiscalDocumentType: string
{
    case Nfe = 'nfe';
    case Nfse = 'nfse';
    case Nfce = 'nfce';
    case NfPurchase = 'nf_purchase';
    case RentalInvoice = 'rental_invoice';

    public function label(): string
    {
        return match ($this) {
            self::Nfe => 'NF-e',
            self::Nfse => 'NFS-e',
            self::Nfce => 'NFC-e',
            self::NfPurchase => 'NF Compra',
            self::RentalInvoice => 'Fatura de locação',
        };
    }

    public function isFiscalTransmission(): bool
    {
        return $this !== self::RentalInvoice;
    }
}
