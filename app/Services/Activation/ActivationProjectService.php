<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProjectStatus;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProject;
use App\Support\Storage\UserFileStorage;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ActivationProjectService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?string $userId): ActivationProject
    {
        return ActivationProject::query()->create([
            'name' => $data['name'],
            'objective' => $data['objective'] ?? null,
            'segment' => $data['segment'] ?? null,
            'responsible_name' => $data['responsible_name'] ?? null,
            'period_start' => $data['period_start'] ?? null,
            'period_end' => $data['period_end'] ?? null,
            'status' => ActivationProjectStatus::Draft,
            'created_by' => $userId,
        ]);
    }

    public function confirmRental(ActivationProject $project): ActivationProject
    {
        $project->update(['rental_confirmed' => true]);

        return $project->fresh();
    }

    /**
     * @return array{allowed: bool, reason: string|null}
     */
    public function deleteEligibility(ActivationProject $project): array
    {
        if ($project->status === ActivationProjectStatus::Ready) {
            return [
                'allowed' => false,
                'reason' => 'Projetos marcados como prontos não podem ser excluídos pelo Implanter Agent.',
            ];
        }

        $approvedCount = $project->proposals()
            ->where('status', ActivationProposalStatus::Approved)
            ->count();

        if ($approvedCount > 0 && $project->status === ActivationProjectStatus::Ready) {
            return [
                'allowed' => false,
                'reason' => 'Projetos prontos com cadastro já materializado não podem ser excluídos.',
            ];
        }

        if ($approvedCount > 0) {
            return [
                'allowed' => true,
                'reason' => 'Cadastros já aprovados permanecem no ERP; apenas o lote e propostas pendentes serão removidos.',
            ];
        }

        return ['allowed' => true, 'reason' => null];
    }

    public function delete(ActivationProject $project): void
    {
        $eligibility = $this->deleteEligibility($project);

        if (! $eligibility['allowed']) {
            throw new InvalidArgumentException($eligibility['reason'] ?? 'Não é possível excluir este projeto.');
        }

        DB::transaction(function () use ($project) {
            foreach ($project->files()->get() as $file) {
                $path = $file->storage_path;

                if (is_string($path) && $path !== '') {
                    UserFileStorage::delete($path);
                }
            }

            $project->files()->delete();
            $project->proposals()->delete();
            $project->delete();
        });
    }
}
