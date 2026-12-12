<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProposal;
use App\Models\PaymentMethod;

final class ActivationPaymentMethodProposalService
{
    /**
     * Mapeia tPag (NF-e) para descrição humana.
     *
     * @var array<string, string>
     */
    private const TPAG_LABELS = [
        '01' => 'Dinheiro',
        '02' => 'Cheque',
        '03' => 'Cartão de crédito',
        '04' => 'Cartão de débito',
        '05' => 'Crédito loja',
        '10' => 'Vale alimentação',
        '11' => 'Vale refeição',
        '12' => 'Vale presente',
        '13' => 'Vale combustível',
        '15' => 'Boleto bancário',
        '16' => 'Depósito bancário',
        '17' => 'PIX',
        '18' => 'Transferência',
        '99' => 'Outros',
    ];

    /**
     * @param  array<string, mixed>  $normalized
     */
    public function proposeForFile(ActivationFile $file, array $normalized): void
    {
        $rows = $normalized['payments']['methods'] ?? [];

        if ($rows === []) {
            return;
        }

        $projectId = (string) $file->activation_project_id;

        foreach ($rows as $row) {
            $tPag = str_pad((string) ($row['t_pag'] ?? '99'), 2, '0', STR_PAD_LEFT);
            $naturalKey = 'payment_method:t_pag:'.$tPag;

            if (ActivationProposal::query()
                ->where('activation_project_id', $projectId)
                ->where('natural_key', $naturalKey)
                ->exists()) {
                continue;
            }

            $label = self::TPAG_LABELS[$tPag] ?? 'Forma '.$tPag;
            $existing = PaymentMethod::query()
                ->where('active', true)
                ->where('name', 'like', '%'.$label.'%')
                ->first();

            ActivationProposal::query()->create([
                'activation_project_id' => $projectId,
                'activation_file_id' => $file->id,
                'kind' => ActivationProposalKind::PaymentMethod,
                'status' => ActivationProposalStatus::Pending,
                'review_state' => ActivationProposalReviewState::Ready,
                'match_status' => $existing !== null
                    ? ActivationProposalMatchStatus::Existing
                    : ActivationProposalMatchStatus::New,
                'natural_key' => $naturalKey,
                'payload' => [
                    't_pag' => $tPag,
                    'name' => $label,
                    'suggested_code' => $tPag,
                    'payment_method_id' => $existing?->id,
                ],
                'current_snapshot' => $existing !== null ? [
                    'id' => $existing->id,
                    'name' => $existing->name,
                ] : null,
            ]);
        }
    }
}
