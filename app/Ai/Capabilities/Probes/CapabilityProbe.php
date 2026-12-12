<?php

namespace App\Ai\Capabilities\Probes;

use App\Ai\Capabilities\CapabilityScope;

/**
 * Verificação determinística (SQL/serviço) usada pelas capacidades do copiloto.
 * A IA interpreta os fatos; números e registros vêm sempre daqui.
 */
interface CapabilityProbe
{
    public function key(): string;

    /** O que foi verificado, em linguagem do usuário (alimenta "aspectos analisados"). */
    public function label(): string;

    /** Permissão exigida para rodar a verificação e ver seus registros. */
    public function permission(): string;

    public function supports(CapabilityScope $scope): bool;

    public function run(CapabilityScope $scope): ProbeResult;
}
