<?php

namespace App\Support\Partner;

use App\Models\Partner;
use Illuminate\Validation\ValidationException;

/**
 * RN-PAR-05 (QA2-COM-031): parceiro inativo não recebe documento novo, em nenhum caminho (tela, conversão,
 * API, copiloto, duplicação). Documentos existentes continuam editáveis com o mesmo parceiro.
 * Chamado pelos serviços de criação, que são a porta única de tela, API e IA (RN-AUD-06).
 */
class InactivePartnerGuard
{
    public const INACTIVE_STATUS = 'inactive';

    /**
     * @throws ValidationException
     */
    public static function assertActive(mixed $partnerId, string $field = 'partner_id'): void
    {
        $message = self::violation($partnerId);

        if ($message !== null) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /**
     * Mensagem de recusa quando o parceiro está inativo (null = pode).
     */
    public static function violation(mixed $partnerId): ?string
    {
        if (! is_string($partnerId) || $partnerId === '') {
            return null;
        }

        $partner = Partner::query()->whereKey($partnerId)->first(['id', 'name', 'status']);

        if ($partner === null || (string) $partner->status !== self::INACTIVE_STATUS) {
            return null;
        }

        return "O parceiro \"{$partner->name}\" está inativo e não pode receber documento novo. Reative o cadastro ou escolha outro parceiro.";
    }

    /**
     * Na edição, manter o parceiro já gravado é permitido; trocar para um parceiro inativo, não.
     *
     * @throws ValidationException
     */
    public static function assertActiveOnChange(mixed $partnerId, ?string $currentPartnerId, string $field = 'partner_id'): void
    {
        if (is_string($partnerId) && $partnerId !== '' && $partnerId === $currentPartnerId) {
            return;
        }

        self::assertActive($partnerId, $field);
    }
}
