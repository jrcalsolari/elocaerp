<?php

namespace App\Enums;

enum RentalBillingMode: string
{
    case InvoiceAndNfse = 'invoice_and_nfse';
    case InvoiceOnly = 'invoice_only';
    case NfseOnly = 'nfse_only';

    public function label(): string
    {
        return match ($this) {
            self::InvoiceAndNfse => 'Fatura de locação + NFS-e',
            self::InvoiceOnly => 'Somente fatura de locação',
            self::NfseOnly => 'Somente NFS-e',
        };
    }

    public function generatesRentalInvoice(): bool
    {
        return $this === self::InvoiceAndNfse || $this === self::InvoiceOnly;
    }

    public function generatesNfse(): bool
    {
        return $this === self::InvoiceAndNfse || $this === self::NfseOnly;
    }
}
