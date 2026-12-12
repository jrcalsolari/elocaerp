<?php

namespace App\Enums;

enum InboundSignatureAlgorithm: string
{
    case Sha256 = 'sha256';
    case Sha512 = 'sha512';
    case Sha1 = 'sha1';

    public function label(): string
    {
        return match ($this) {
            self::Sha256 => 'HMAC-SHA256',
            self::Sha512 => 'HMAC-SHA512',
            self::Sha1 => 'HMAC-SHA1 (legado)',
        };
    }
}
