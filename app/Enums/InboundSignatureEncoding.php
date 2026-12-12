<?php

namespace App\Enums;

enum InboundSignatureEncoding: string
{
    case Hex = 'hex';
    case Base64 = 'base64';

    public function label(): string
    {
        return match ($this) {
            self::Hex => 'Hexadecimal',
            self::Base64 => 'Base64',
        };
    }
}
