<?php

namespace App\Services\Organization;

use App\Models\Branch;
use Illuminate\Support\Facades\DB;

class BranchService
{
    public function __construct(
        private readonly BranchAttendanceService $attendanceService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Branch
    {
        return DB::transaction(function () use ($data) {
            $attendance = $data['attendance'] ?? null;
            unset($data['attendance']);

            if (! empty($data['is_main'])) {
                Branch::query()->update(['is_main' => false]);
            }

            $branch = Branch::query()->create($data);

            if ($attendance) {
                $this->attendanceService->sync($branch, $attendance);
            } else {
                $this->attendanceService->seedDefaults($branch);
            }

            return $branch;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Branch $branch, array $data): Branch
    {
        return DB::transaction(function () use ($branch, $data) {
            $attendance = $data['attendance'] ?? null;
            unset($data['attendance']);

            if (! empty($data['is_main'])) {
                Branch::query()->where('id', '!=', $branch->id)->update(['is_main' => false]);
            }

            $branch->update($data);

            if ($attendance !== null) {
                $this->attendanceService->sync($branch, $attendance);
            }

            return $branch->fresh();
        });
    }
}
