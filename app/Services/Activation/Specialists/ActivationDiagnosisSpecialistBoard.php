<?php

declare(strict_types=1);

namespace App\Services\Activation\Specialists;

/**
 * Roda os especialistas do diagnóstico, cada um no próprio assunto.
 */
final class ActivationDiagnosisSpecialistBoard
{
    public function __construct(
        private readonly NcmDiagnosisSpecialist $ncm,
        private readonly NcmDiagnosisReviewer $ncmReviewer,
        private readonly CstDiagnosisSpecialist $cst,
        private readonly CstDiagnosisReviewer $cstReviewer,
        private readonly RateDiagnosisSpecialist $rates,
        private readonly RateDiagnosisReviewer $rateReviewer,
        private readonly IbsCbsDiagnosisSpecialist $ibsCbs,
        private readonly IbsCbsDiagnosisReviewer $ibsReviewer,
        private readonly TaxConsistencyDiagnosisSpecialist $consistency,
        private readonly TaxConsistencyDiagnosisReviewer $consistencyReviewer,
        private readonly DocumentDiagnosisSpecialist $document,
        private readonly DocumentDiagnosisReviewer $documentReviewer,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $ncmRows
     * @param  list<array<string, mixed>>  $taxFindings
     * @param  list<array<string, mixed>>  $auditFindings
     * @return array{headline: string, specialists: list<array<string, mixed>>}
     */
    public function compose(array $ncmRows, array $taxFindings, array $auditFindings): array
    {
        $ncm = $this->ncm->review($ncmRows);
        $cst = $this->cst->review($taxFindings);
        $rates = $this->rates->review($taxFindings);
        $ibs = $this->ibsCbs->review($taxFindings);
        $consistency = $this->consistency->review($taxFindings);
        $document = $this->document->review($auditFindings);

        $specialists = [
            $this->publish($ncm, $this->ncmReviewer->check($ncmRows, $ncm)),
            $this->publish($cst, $this->cstReviewer->check($taxFindings, $cst)),
            $this->publish($rates, $this->rateReviewer->check($taxFindings, $rates)),
            $this->publish($ibs, $this->ibsReviewer->check($taxFindings, $ibs)),
            $this->publish($consistency, $this->consistencyReviewer->check($taxFindings, $consistency)),
            $this->publish($document, $this->documentReviewer->check($auditFindings, $document)),
        ];

        $attention = 0;
        $corrected = 0;
        $disputed = 0;

        foreach ($specialists as $specialist) {
            if (($specialist['verdict'] ?? '') === 'attention') {
                $attention++;
            }

            if (($specialist['verdict'] ?? '') === 'corrected') {
                $corrected++;
            }

            if (($specialist['verdict'] ?? '') === 'disputed') {
                $disputed++;
            }
        }

        if ($disputed > 0) {
            $headline = $disputed.' revisor(es) não confirmaram o parecer. Esse ponto não vale como correção automática.';
        } elseif ($attention === 0 && $corrected === 0) {
            $headline = 'Os especialistas conferiram NCM, CST, alíquotas, IBS/CBS e a coerência das notas, e cada revisor confirmou. Nada no XML contradiz as tabelas oficiais.';
        } elseif ($attention === 0) {
            $headline = 'Os especialistas corrigiram o que a tabela oficial contradiz e os revisores confirmaram. Nada ficou sem decisão.';
        } else {
            $headline = $attention.' especialista(s) encontraram divergência que precisa de decisão na etapa Propostas.'
                .($corrected > 0 ? ' '.$corrected.' correção(ões) foram confirmadas pelo revisor.' : '');
        }

        return [
            'headline' => $headline,
            'specialists' => $specialists,
        ];
    }

    /**
     * @param  array<string, mixed>  $analysis
     * @param  array{title: string, agrees: bool, summary: string}  $review
     * @return array<string, mixed>
     */
    private function publish(array $analysis, array $review): array
    {
        $analysis['reviewer'] = $review;

        if ($review['agrees'] !== true) {
            $analysis['verdict'] = 'disputed';
        }

        return $analysis;
    }
}
