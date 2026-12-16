<?php

namespace App\Services;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

class LearnerModulePopularityService
{
    // FR-L41, AB-19, AC-75: count distinct non-deleted Learners who started a pre-test, regardless of completion date.
    public function learnerCounts(array $moduleIds): array
    {
        $counts = array_fill_keys(array_map('intval', $moduleIds), 0);
        if ($counts === []) {
            return [];
        }

        $rows = DB::table('test_attempts as attempts')
            ->join('users', 'users.id', '=', 'attempts.user_id')
            ->whereIn('attempts.module_id', $moduleIds)
            ->where('attempts.type', 'pre')
            ->where('users.role', Role::Learner->value)
            ->whereNull('users.deleted_at')
            ->select('attempts.module_id')
            ->selectRaw('COUNT(DISTINCT attempts.user_id) as learner_count')
            ->groupBy('attempts.module_id')
            ->get();

        foreach ($rows as $row) {
            $counts[(int) $row->module_id] = (int) $row->learner_count;
        }

        return $counts;
    }

    // FR-L41, AB-19, AC-75: rank visible modules by unique Learner count with a stable ID tie-breaker.
    public function ranks(array $learnerCounts): array
    {
        $moduleIds = array_keys($learnerCounts);
        usort($moduleIds, function (int $leftId, int $rightId) use ($learnerCounts): int {
            $countDifference = $learnerCounts[$rightId] <=> $learnerCounts[$leftId];

            return $countDifference !== 0 ? $countDifference : $leftId <=> $rightId;
        });

        $ranks = [];
        foreach ($moduleIds as $index => $moduleId) {
            $ranks[$moduleId] = $index + 1;
        }

        return $ranks;
    }

    // FR-L41, AC-75: keep the normal module list ordering separate from the dedicated trending list.
    public function sortModulesByPopularity(
        EloquentCollection $modules,
        array $learnerCounts,
    ): EloquentCollection {
        return $modules->sort(function ($left, $right) use ($learnerCounts): int {
            $countDifference = $learnerCounts[(int) $right->id] <=> $learnerCounts[(int) $left->id];

            return $countDifference !== 0
                ? $countDifference
                : (int) $left->id <=> (int) $right->id;
        })->values();
    }
}
