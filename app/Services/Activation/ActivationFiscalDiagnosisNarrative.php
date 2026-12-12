<?php

declare(strict_types=1);

namespace App\Services\Activation;

/**
 * Texto do diagnóstico fiscal a partir do XML, sem esperar aprovação de cadastro.
 */
final class ActivationFiscalDiagnosisNarrative
{
    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $icms
     */
    public function compose(array $report, array $icms = []): string
    {
        $findings = is_array($report['findings'] ?? null) ? $report['findings'] : [];
        $stats = is_array($report['stats'] ?? null) ? $report['stats'] : [];
        $corrections = is_array($report['diagnosis_corrections'] ?? null) ? $report['diagnosis_corrections'] : [];
        $coverage = (string) ($report['coverage'] ?? '');

        $issues = [];
        $info = [];

        foreach ($findings as $finding) {
            if (! is_array($finding)) {
                continue;
            }

            $code = (string) ($finding['code'] ?? '');
            $line = trim((string) ($finding['title'] ?? '')).': '.trim((string) ($finding['message'] ?? ''));

            if (str_starts_with($code, 'prerequisite_') || ($finding['severity'] ?? '') === 'info') {
                $info[] = $line;

                continue;
            }

            $issues[] = $line;
        }

        $high = (int) ($stats['high'] ?? 0);
        $medium = (int) ($stats['medium'] ?? 0);
        $icmsXml = (string) ($icms['xml'] ?? '0.00');
        $prejuizo = (string) ($icms['prejuizo_estimado'] ?? '0.00');
        $economia = (string) ($icms['economia_estimada'] ?? '0.00');
        $ncmFixed = (int) ($corrections['products_ncm_corrected'] ?? 0);
        $taxGroups = (int) ($corrections['tax_groups_proposed'] ?? 0);

        $lines = [
            'Diagnóstico fiscal do lote, feito em cima dos XML emitidos.',
        ];

        if ($issues === [] && $high === 0 && $medium === 0) {
            $lines[] = 'Não há divergência de severidade alta ou média na coerência dos documentos (NCM, CFOP × tipo da nota, totais e ICMS informado).';
        } else {
            $lines[] = 'O que está inconsistente na emissão:';
            foreach (array_slice($issues, 0, 8) as $issue) {
                $lines[] = '- '.$issue;
            }

            $hidden = count($issues) - 8;

            if ($hidden > 0) {
                $lines[] = '- e mais '.$hidden.' achado(s) na lista abaixo.';
            }
        }

        $lines[] = 'ICMS destacado nas notas: R$ '.$icmsXml.'.';

        if (bccomp($prejuizo, '0', 2) > 0) {
            $lines[] = 'Prejuízo estimado contra o motor fiscal: R$ '.$prejuizo.'.';
        } elseif (bccomp($economia, '0', 2) > 0) {
            $lines[] = 'Economia estimada contra o motor fiscal: R$ '.$economia.'.';
        } elseif ($coverage === 'xml_intrinsic_only') {
            $lines[] = 'Ainda não há comparação com o motor do ERP, porque os produtos não estão gravados. O valor de ICMS acima é o que foi emitido, não um prejuízo calculado.';
        } else {
            $lines[] = 'A comparação com o motor fiscal não apontou prejuízo nem economia relevante de ICMS.';
        }

        if ($ncmFixed > 0 || $taxGroups > 0) {
            $lines[] = sprintf(
                'Correções já aplicadas nas propostas: %d produto(s) com NCM ajustado e %d grupo(s) tributário(s) montados a partir do ICMS do XML.',
                $ncmFixed,
                $taxGroups,
            );
        } else {
            $lines[] = 'Nenhuma correção automática de NCM ou de grupo tributário foi necessária além do que o XML já traz.';
        }

        if ($info !== []) {
            $lines[] = 'Contexto, sem bloquear o diagnóstico: '.$info[0];
        }

        $lines[] = 'Próximo passo: na etapa Propostas, confirme ou rejeite o que já está corrigido. A importação só grava o que você aceitar.';

        return implode("\n\n", $lines);
    }
}
