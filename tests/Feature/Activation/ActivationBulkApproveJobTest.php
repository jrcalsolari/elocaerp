<?php

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Jobs\Activation\ActivationBulkApproveProposalsJob;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('bulk approve enfileira job quando há muitas propostas', function () {
    withTenant(function () {
        Queue::fake();

        $project = ActivationProject::query()->create([
            'name' => 'Bulk async',
            'status' => 'collecting',
            'fiscal_review_status' => 'awaiting_cadastros',
        ]);

        for ($i = 0; $i < 45; $i++) {
            ActivationProposal::query()->create([
                'activation_project_id' => $project->id,
                'kind' => ActivationProposalKind::Partner,
                'status' => ActivationProposalStatus::Pending,
                'review_state' => ActivationProposalReviewState::Ready,
                'match_status' => ActivationProposalMatchStatus::New,
                'natural_key' => 'partner:bulk:'.$i.':client',
                'payload' => ['name' => 'P '.$i, 'document' => '12345678901', 'is_client' => true],
            ]);
        }

        $this->post(route('platform.activation.proposals.bulk-approve', $project), [
            'kind' => ActivationProposalKind::Partner->value,
        ])->assertRedirect()->assertSessionHas('success');

        Queue::assertPushed(ActivationBulkApproveProposalsJob::class);
    });
});
